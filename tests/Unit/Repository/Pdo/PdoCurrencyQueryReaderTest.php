<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdoCurrencyQueryReader::class)]
/**
 * Unit coverage for PDO query reader exact content lookup and nullable content mapping.
 */
final class PdoCurrencyQueryReaderTest extends TestCase
{
    #[Test]
    public function findContent_returns_the_exact_content_row(): void
    {
        $row = [
            'id' => 4,
            'currency_id' => 7,
            'language_code' => 'ar',
            'name' => 'دولار أمريكي',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow($row));

        $content = $reader->findContent(7, 'ar');

        self::assertNotNull($content);
        self::assertSame(4, $content->id);
        self::assertSame(7, $content->currencyId);
        self::assertSame('ar', $content->languageCode);
        self::assertSame('دولار أمريكي', $content->name);
    }

    #[Test]
    public function findContent_returns_null_when_the_exact_identity_is_absent(): void
    {
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow(false));

        self::assertNull($reader->findContent(7, 'fr'));
        self::assertNull($reader->findContent(7, null));
    }

    #[Test]
    public function findContentById_returns_the_stored_row_or_null(): void
    {
        $row = [
            'id' => 4,
            'currency_id' => 7,
            'language_code' => null,
            'name' => 'US Dollar',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];

        $found = (new PdoCurrencyQueryReader($this->pdoReturningRow($row)))->findContentById(4);
        self::assertNotNull($found);
        self::assertNull($found->languageCode);
        self::assertSame('US Dollar', $found->name);

        self::assertNull((new PdoCurrencyQueryReader($this->pdoReturningRow(false)))->findContentById(4));
    }

    #[Test]
    public function findById_returns_exact_content_name_and_language_code(): void
    {
        $base = [
            'id' => 7,
            'code' => 'USD',
            'symbol' => '$',
            'is_active' => 1,
            'display_order' => 1,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
            'decimal_places' => 2,
        ];

        $withContent = (new PdoCurrencyQueryReader($this->pdoReturningRow($base + [
            'name' => 'US Dollar',
            'content_language_code' => 'en',
        ])))->findById(7, 'en');
        self::assertNotNull($withContent);
        self::assertSame('US Dollar', $withContent->name);
        self::assertSame('en', $withContent->languageCode);
        self::assertTrue($withContent->hasContent());

        $withoutContent = (new PdoCurrencyQueryReader($this->pdoReturningRow($base + [
            'name' => null,
            'content_language_code' => null,
        ])))->findById(7, 'fr');
        self::assertNotNull($withoutContent);
        self::assertNull($withoutContent->name);
        self::assertFalse($withoutContent->hasContent());
        self::assertNull((new PdoCurrencyQueryReader($this->pdoReturningRow(false)))->findById(7, 'en'));
    }

    #[Test]
    public function findByCode_normalizes_code_and_binds_exact_language(): void
    {
        $captured = [];
        $capturedSql = '';
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturnCallback(
            static function (string $param, mixed $value, int $type) use (&$captured): bool {
                $captured[$param] = [$value, $type];

                return true;
            },
        );
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn([
            'id' => 7,
            'code' => 'USD',
            'symbol' => '$',
            'is_active' => 1,
            'display_order' => 1,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
            'decimal_places' => 2,
            'name' => 'US Dollar',
            'content_language_code' => 'en',
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(
            static function (string $query) use (&$capturedSql, $stmt): PDOStatement {
                $capturedSql = $query;

                return $stmt;
            },
        );

        $dto = (new PdoCurrencyQueryReader($pdo))->findByCode(" usd \n", 'en');

        self::assertNotNull($dto);
        self::assertSame('USD', $dto->code);
        self::assertSame('US Dollar', $dto->name);
        self::assertSame('en', $dto->languageCode);
        self::assertStringContainsString('WHERE c.`code` = :code', $capturedSql);
        self::assertSame(['USD', PDO::PARAM_STR], $captured[':code']);
        self::assertSame(['en', PDO::PARAM_STR], $captured[':content_language_select']);
        self::assertSame(['en', PDO::PARAM_STR], $captured[':content_language_join']);
    }

    #[Test]
    public function findByCode_returns_null_when_no_row_matches(): void
    {
        self::assertNull((new PdoCurrencyQueryReader($this->pdoReturningRow(false)))->findByCode('ZZZ', 'en'));
    }

    /** @return iterable<string, array{mixed, int}> */
    public static function validMaxDisplayOrderValues(): iterable
    {
        yield 'numeric string' => ['5', 5];
        yield 'integer zero' => [0, 0];
        yield 'max unsigned int' => ['4294967295', 4294967295];
    }

    #[Test]
    #[DataProvider('validMaxDisplayOrderValues')]
    public function maxDisplayOrder_maps_valid_scalars(mixed $value, int $expected): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchColumn')->willReturn($value);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        self::assertSame($expected, (new PdoCurrencyQueryReader($pdo))->maxDisplayOrder());
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformedMaxDisplayOrderValues(): iterable
    {
        yield 'non-numeric string' => ['not-a-number'];
        yield 'decimal string' => ['5.5'];
        yield 'negative' => [-1];
        yield 'out of range' => ['4294967296'];
        yield 'boolean false' => [false];
        yield 'null' => [null];
    }

    #[Test]
    #[DataProvider('malformedMaxDisplayOrderValues')]
    public function maxDisplayOrder_throws_hydration_failure_for_malformed_scalars(mixed $value): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchColumn')->willReturn($value);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $this->expectException(CurrencyHydrationException::class);

        (new PdoCurrencyQueryReader($pdo))->maxDisplayOrder();
    }

    #[Test]
    public function prepareFailureIsWrappedAsPersistenceException(): void
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $this->expectException(CurrencyPersistenceException::class);
        $this->expectExceptionMessage('PDO::prepare() failed');

        (new PdoCurrencyQueryReader($pdo))->findContent(1, null);
    }

    #[Test]
    public function prepare_throwable_is_wrapped_and_preserves_previous(): void
    {
        $failure = new \PDOException('prepare failed');
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willThrowException($failure);

        try {
            (new PdoCurrencyQueryReader($pdo))->findContent(1, null);
            self::fail('PDO prepare throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($failure, $e->getPrevious());
        }
    }

    #[Test]
    public function execute_fetch_and_scalar_pdo_failures_are_wrapped_and_preserve_previous(): void
    {
        $executeFailure = new \PDOException('execute failed');
        $executeStmt = self::createStub(PDOStatement::class);
        $executeStmt->method('bindValue')->willReturn(true);
        $executeStmt->method('execute')->willThrowException($executeFailure);
        $executePdo = self::createStub(PDO::class);
        $executePdo->method('prepare')->willReturn($executeStmt);
        try {
            (new PdoCurrencyQueryReader($executePdo))->findContent(1, null);
            self::fail('PDO execute throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($executeFailure, $e->getPrevious());
        }

        $fetchFailure = new \PDOException('fetch failed');
        $fetchStmt = self::createStub(PDOStatement::class);
        $fetchStmt->method('bindValue')->willReturn(true);
        $fetchStmt->method('execute')->willReturn(true);
        $fetchStmt->method('fetch')->willThrowException($fetchFailure);
        $fetchPdo = self::createStub(PDO::class);
        $fetchPdo->method('prepare')->willReturn($fetchStmt);
        try {
            (new PdoCurrencyQueryReader($fetchPdo))->findById(1, null);
            self::fail('PDO fetch throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($fetchFailure, $e->getPrevious());
        }

        $fetchAllFailure = new \PDOException('fetchAll failed');
        $fetchAllStmt = self::createStub(PDOStatement::class);
        $fetchAllStmt->method('bindValue')->willReturn(true);
        $fetchAllStmt->method('execute')->willReturn(true);
        $fetchAllStmt->method('fetchAll')->willThrowException($fetchAllFailure);
        $fetchAllPdo = self::createStub(PDO::class);
        $fetchAllPdo->method('prepare')->willReturn($fetchAllStmt);
        try {
            (new PdoCurrencyQueryReader($fetchAllPdo))->listActiveCurrencies();
            self::fail('PDO fetchAll throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($fetchAllFailure, $e->getPrevious());
        }

        $scalarFailure = new \PDOException('fetchColumn failed');
        $scalarStmt = self::createStub(PDOStatement::class);
        $scalarStmt->method('execute')->willReturn(true);
        $scalarStmt->method('fetchColumn')->willThrowException($scalarFailure);
        $scalarPdo = self::createStub(PDO::class);
        $scalarPdo->method('prepare')->willReturn($scalarStmt);
        try {
            (new PdoCurrencyQueryReader($scalarPdo))->maxDisplayOrder();
            self::fail('PDO fetchColumn throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($scalarFailure, $e->getPrevious());
        }
    }

    /**
     * @param array<string, mixed>|false $row
     */
    private function pdoReturningRow(array|false $row): PDO
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn($row);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }
}
