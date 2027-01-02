<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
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
    public function update_wraps_unexpected_throwable_and_preserves_previous(): void
    {
        $failure = new RuntimeException('unexpected wrapper failure');
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);
        $repository = new PdoCurrencyCommandRepository($pdo, self::createStub(CurrencyQueryReaderInterface::class));

        try {
            $repository->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));
            self::fail('An unexpected Throwable must surface as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($failure, $e->getPrevious());
            self::assertSame('unexpected wrapper failure', $e->getMessage());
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
    public function updateContent_throws_not_found_when_the_row_disappears_after_update(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('findContentById')->willReturn(null);
        $repository = new PdoCurrencyCommandRepository($pdo, $reader);

        try {
            $repository->updateContent(new UpdateCurrencyContentCommand(5, 'Name'));
            self::fail('A missing read-back row must raise CurrencyContentNotFoundException.');
        } catch (CurrencyContentNotFoundException $e) {
            self::assertStringContainsString('5', $e->getMessage());
        }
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
}
