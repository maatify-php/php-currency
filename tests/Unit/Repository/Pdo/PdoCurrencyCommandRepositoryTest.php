<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(PdoCurrencyCommandRepository::class)]
/**
 * Unit coverage for command repository failure mapping and read-back edge paths.
 */
final class PdoCurrencyCommandRepositoryTest extends TestCase
{
    #[Test]
    public function update_maps_pdo_failure_to_persistence_exception_and_preserves_previous(): void
    {
        $pdoFailure = new PDOException('database unavailable');
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willThrowException($pdoFailure);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        try {
            $repository->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));
            self::fail('A PDO failure must surface as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($pdoFailure, $e->getPrevious());
            self::assertSame('database unavailable', $e->getMessage());
        }
    }

    #[Test]
    public function update_propagates_unexpected_throwable_unchanged_without_blind_wrapping(): void
    {
        $failure = new RuntimeException('unexpected external failure');
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        try {
            $repository->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));
            self::fail('An unexpected non-storage Throwable must not be blindly wrapped.');
        } catch (RuntimeException $e) {
            self::assertSame($failure, $e);
        }
    }

    #[Test]
    public function duplicate_key_mapping_uses_driver_code_evidence_and_preserves_previous(): void
    {
        $pdoFailure = new PDOException(
            "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'usd' for key 'uq_maa_currency_currencies_code'",
        );
        $pdoFailure->errorInfo = [
            '23000',
            1062,
            "Duplicate entry 'usd' for key 'uq_maa_currency_currencies_code'",
        ];
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willThrowException($pdoFailure);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        try {
            $repository->update(new UpdateCurrencyCommand(1, 'usd', '$', true, 2));
            self::fail('MySQL 1062 on the code unique constraint must raise a typed conflict.');
        } catch (CurrencyCodeAlreadyExistsException $e) {
            self::assertSame($pdoFailure, $e->getPrevious());
            self::assertStringContainsString('usd', $e->getMessage());
        }
    }

    #[Test]
    public function non_duplicate_integrity_error_is_wrapped_as_persistence_not_conflict(): void
    {
        $pdoFailure = new PDOException(
            'SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row',
        );
        $pdoFailure->errorInfo = ['23000', 1452, 'Cannot add or update a child row'];
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willThrowException($pdoFailure);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        try {
            $repository->createContent(new CreateCurrencyContentCommand(1, null, 'Name'));
            self::fail('Any non-1062 PDO error must propagate as wrapped persistence failure.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($pdoFailure, $e->getPrevious());
        }
    }

    #[Test]
    public function updateStatus_Delete_and_locked_scope_wrap_pdo_failures(): void
    {
        $pdoFailure = new PDOException('connection lost');
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willThrowException($pdoFailure);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        foreach ([
            fn() => $repository->updateStatus(new UpdateCurrencyStatusCommand(1, false)),
            fn() => $repository->deleteContent(new DeleteCurrencyContentCommand(1)),
        ] as $operation) {
            try {
                $operation();
                self::fail('PDO failure must wrap as CurrencyPersistenceException.');
            } catch (CurrencyPersistenceException $e) {
                self::assertSame($pdoFailure, $e->getPrevious());
            }
        }

        $lockedPdo = self::createStub(PDO::class);
        $lockedPdo->method('inTransaction')->willReturnOnConsecutiveCalls(false, true, false);
        $lockedPdo->method('beginTransaction')->willReturn(true);
        $lockedPdo->method('prepare')->willThrowException($pdoFailure);
        $lockedPdo->method('rollBack')->willReturn(true);
        $lockedRepository = new PdoCurrencyCommandRepository($lockedPdo, self::createStub(CurrencyQueryReaderInterface::class));
        try {
            $lockedRepository->withLockedCurrency(
                1,
                static function (CurrencyDTO $currency): CurrencyDTO {
                    throw new RuntimeException('not reached');
                },
            );
            self::fail('PDO failure during locked read must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($pdoFailure, $e->getPrevious());
        }
    }

    #[Test]
    public function prepare_failure_is_wrapped_for_repository_write_methods(): void
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn(false);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));
        $operations = [
            fn() => $repository->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2)),
            fn() => $repository->updateStatus(new UpdateCurrencyStatusCommand(1, false)),
            fn() => $repository->createContent(new CreateCurrencyContentCommand(1, null, 'Name')),
            fn() => $repository->updateContent(new UpdateCurrencyContentCommand(1, 'Name')),
            fn() => $repository->deleteContent(new DeleteCurrencyContentCommand(1)),
        ];

        foreach ($operations as $operation) {
            try {
                $operation();
                self::fail('PDO prepare failure must surface as CurrencyPersistenceException.');
            } catch (CurrencyPersistenceException $e) {
                self::assertStringContainsString('PDO::prepare() failed', $e->getMessage());
            }
        }
    }

    #[Test]
    public function updateContent_returns_false_when_no_row_matched(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('rowCount')->willReturn(0);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $repository = new PdoCurrencyCommandRepository($pdo, $reader);

        self::assertFalse($repository->updateContent(new UpdateCurrencyContentCommand(5, 'Name')));
    }

    #[Test]
    public function update_updateStatus_updateContent_and_deleteContent_report_changed_state(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('rowCount')->willReturn(1);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        self::assertTrue($repository->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2)));
        self::assertTrue($repository->updateStatus(new UpdateCurrencyStatusCommand(1, false)));
        self::assertTrue($repository->updateContent(new UpdateCurrencyContentCommand(5, 'Name')));
        self::assertTrue($repository->deleteContent(new DeleteCurrencyContentCommand(5)));
    }

    #[Test]
    public function deleteContent_returns_false_when_no_row_matched(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('rowCount')->willReturn(0);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        self::assertFalse($repository->deleteContent(new DeleteCurrencyContentCommand(5)));
    }

    #[Test]
    public function createContent_returns_the_verified_generated_identity(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $pdo->method('lastInsertId')->willReturn('5');
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('findContentById')->willReturn(
            new CurrencyContentDTO(5, 1, null, 'Name', '2026-01-01 00:00:00', null),
        );
        $repository = new PdoCurrencyCommandRepository($pdo, $reader);

        self::assertSame(5, $repository->createContent(new CreateCurrencyContentCommand(1, null, 'Name')));
    }

    #[Test]
    public function createContent_throws_not_found_when_the_read_back_row_is_missing(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $pdo->method('lastInsertId')->willReturn('5');
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('findContentById')->willReturn(null);
        $repository = new PdoCurrencyCommandRepository($pdo, $reader);

        try {
            $repository->createContent(new CreateCurrencyContentCommand(1, null, 'Name'));
            self::fail('A missing read-back row after insert must raise CurrencyContentNotFoundException.');
        } catch (CurrencyContentNotFoundException $e) {
            self::assertStringContainsString('5', $e->getMessage());
        }
    }

    /** @return iterable<string, array{string|false}> */
    public static function invalidInsertIds(): iterable
    {
        yield 'false' => [false];
        yield 'empty string' => [''];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'leading zero' => ['05'];
        yield 'non-numeric' => ['abc'];
        yield 'decimal' => ['5.0'];
        yield 'above unsigned int' => ['4294967296'];
    }

    #[Test]
    #[DataProvider('invalidInsertIds')]
    public function createContent_rejects_invalid_generated_identity(string|false $rawInsertId): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $pdo->method('lastInsertId')->willReturn($rawInsertId);
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('findContentById')->willReturn(null);
        $repository = new PdoCurrencyCommandRepository($pdo, $reader);

        $this->expectException(CurrencyPersistenceException::class);
        $this->expectExceptionMessage('identity');

        $repository->createContent(new CreateCurrencyContentCommand(1, null, 'Name'));
    }
}
