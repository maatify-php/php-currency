<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdoCurrencyDropdownQuery::class)]
/**
 * Unit coverage for PDO dropdown exact-language binding, nullable names, SQL shape, and row mapping.
 */
final class PdoCurrencyDropdownQueryTest extends TestCase
{
    #[Test]
    public function findById_returns_exact_language_content_and_binds_nullable_language(): void
    {
        $captured = [];
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturnCallback(
            static function (string $param, mixed $value, int $type) use (&$captured): bool {
                $captured[$param] = [$value, $type];

                return true;
            },
        );
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn([
            'id' => '1',
            'name' => 'US Dollar',
            'content_language_code' => 'en',
            'code' => 'USD',
            'symbol' => '$',
            'decimal_places' => '2',
            'is_active' => '1',
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $item = (new PdoCurrencyDropdownQuery($pdo))->findById(1, 'en');

        self::assertNotNull($item);
        self::assertSame('US Dollar', $item->name);
        self::assertSame('en', $item->languageCode);
        self::assertTrue($item->hasContent());
        self::assertSame(['en', PDO::PARAM_STR], $captured[':content_language_select']);
        self::assertSame(['en', PDO::PARAM_STR], $captured[':content_language_join']);
        self::assertSame([1, PDO::PARAM_INT], $captured[':id']);
    }

    #[Test]
    public function findById_exposes_null_name_when_exact_content_is_absent_and_binds_null_language(): void
    {
        $captured = [];
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturnCallback(
            static function (string $param, mixed $value, int $type) use (&$captured): bool {
                $captured[$param] = [$value, $type];

                return true;
            },
        );
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn([
            'id' => '1',
            'name' => null,
            'content_language_code' => null,
            'code' => 'USD',
            'symbol' => '$',
            'decimal_places' => null,
            'is_active' => '1',
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $item = (new PdoCurrencyDropdownQuery($pdo))->findById(1);

        self::assertNotNull($item);
        self::assertNull($item->name);
        self::assertNull($item->languageCode);
        self::assertFalse($item->hasContent());
        self::assertSame([null, PDO::PARAM_NULL], $captured[':content_language_select']);
        self::assertSame([null, PDO::PARAM_NULL], $captured[':content_language_join']);
    }

    #[Test]
    public function findById_returns_null_when_the_currency_row_is_missing(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(false);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        self::assertNull((new PdoCurrencyDropdownQuery($pdo))->findById(999999));
    }

    #[Test]
    public function findByCode_normalizes_the_code_and_binds_exact_language(): void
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
            'id' => '1',
            'name' => 'US Dollar',
            'content_language_code' => 'ar',
            'code' => 'USD',
            'symbol' => '$',
            'decimal_places' => '2',
            'is_active' => '1',
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(
            static function (string $query) use (&$capturedSql, $stmt): PDOStatement {
                $capturedSql = $query;

                return $stmt;
            },
        );

        $item = (new PdoCurrencyDropdownQuery($pdo))->findByCode(" usd \n", 'ar');

        self::assertNotNull($item);
        self::assertSame('USD', $item->code);
        self::assertSame('ar', $item->languageCode);
        self::assertStringContainsString('WHERE c.`code` = :code LIMIT 1', $capturedSql);
        self::assertSame(['USD', PDO::PARAM_STR], $captured[':code']);
        self::assertSame(['ar', PDO::PARAM_STR], $captured[':content_language_select']);
        self::assertSame(['ar', PDO::PARAM_STR], $captured[':content_language_join']);
    }

    #[Test]
    public function findByCode_returns_null_when_the_currency_row_is_missing(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn(false);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        self::assertNull((new PdoCurrencyDropdownQuery($pdo))->findByCode('ZZZ', 'en'));
    }

    #[Test]
    public function listActiveForDropdown_maps_all_rows_without_trimming_and_uses_active_ordering_sql(): void
    {
        $capturedSql = '';
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchAll')->willReturn([
            [
                'id' => '1',
                'name' => ' US Dollar ',
                'content_language_code' => 'en',
                'code' => 'USD',
                'symbol' => '$',
                'decimal_places' => '2',
                'is_active' => '1',
            ],
            [
                'id' => '2',
                'name' => null,
                'content_language_code' => 'en',
                'code' => 'EUR',
                'symbol' => '€',
                'decimal_places' => null,
                'is_active' => 0,
            ],
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturnCallback(
            static function (string $query) use (&$capturedSql, $stmt): PDOStatement {
                $capturedSql = $query;

                return $stmt;
            },
        );

        $collection = (new PdoCurrencyDropdownQuery($pdo))->listActiveForDropdown('en');

        self::assertStringContainsString(
            'WHERE c.`is_active` = 1 ORDER BY c.`display_order` ASC, c.`id` ASC',
            $capturedSql,
        );
        self::assertCount(2, $collection->items);
        self::assertSame(['USD', 'EUR'], array_map(static fn($item): string => $item->code, $collection->items));
        self::assertSame(' US Dollar ', $collection->items[0]->name);
        self::assertSame(2, $collection->items[0]->decimalPlaces);
        self::assertNull($collection->items[1]->name);
        self::assertNull($collection->items[1]->decimalPlaces);
        self::assertSame(0, $collection->items[1]->isActive);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function malformedRows(): iterable
    {
        $valid = [
            'id' => '1',
            'name' => 'US Dollar',
            'content_language_code' => 'en',
            'code' => 'USD',
            'symbol' => '$',
            'decimal_places' => '2',
            'is_active' => '1',
        ];

        yield 'missing id' => [array_merge($valid, ['id' => null])];
        yield 'zero id' => [array_merge($valid, ['id' => '0'])];
        yield 'negative id' => [array_merge($valid, ['id' => '-1'])];
        yield 'decimal id' => [array_merge($valid, ['id' => '1.5'])];
        yield 'array name' => [array_merge($valid, ['name' => ['bad']])];
        yield 'blank name' => [array_merge($valid, ['name' => '   '])];
        yield 'blank code' => [array_merge($valid, ['code' => '   '])];
        yield 'malformed code' => [array_merge($valid, ['code' => 'US'])];
        yield 'null symbol' => [array_merge($valid, ['symbol' => null])];
        yield 'null active' => [array_merge($valid, ['is_active' => null])];
        yield 'two active' => [array_merge($valid, ['is_active' => '2'])];
        yield 'boolean active' => [array_merge($valid, ['is_active' => true])];
        yield 'non-string language' => [array_merge($valid, ['content_language_code' => 42])];
        yield 'array decimal places' => [array_merge($valid, ['decimal_places' => []])];
        yield 'negative decimal places' => [array_merge($valid, ['decimal_places' => '-1'])];
        yield 'out-of-range decimal places' => [array_merge($valid, ['decimal_places' => '5'])];
        yield 'decimal decimal places' => [array_merge($valid, ['decimal_places' => '2.5'])];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[Test]
    #[DataProvider('malformedRows')]
    public function listActiveForDropdown_throws_hydration_failure_for_malformed_rows(array $row): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchAll')->willReturn([$row]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $this->expectException(CurrencyHydrationException::class);

        (new PdoCurrencyDropdownQuery($pdo))->listActiveForDropdown('en');
    }

    #[Test]
    public function prepareFailureIsWrappedAsPersistenceException(): void
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $this->expectException(CurrencyPersistenceException::class);
        $this->expectExceptionMessage('PDO::prepare() failed');

        (new PdoCurrencyDropdownQuery($pdo))->findById(1);
    }

    #[Test]
    public function pdo_failures_are_wrapped_and_preserve_previous(): void
    {
        $prepareFailure = new \PDOException('prepare failed');
        $preparePdo = self::createStub(PDO::class);
        $preparePdo->method('prepare')->willThrowException($prepareFailure);
        try {
            (new PdoCurrencyDropdownQuery($preparePdo))->findById(1);
            self::fail('PDO prepare throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($prepareFailure, $e->getPrevious());
        }

        $executeFailure = new \PDOException('execute failed');
        $executeStmt = self::createStub(PDOStatement::class);
        $executeStmt->method('bindValue')->willReturn(true);
        $executeStmt->method('execute')->willThrowException($executeFailure);
        $executePdo = self::createStub(PDO::class);
        $executePdo->method('prepare')->willReturn($executeStmt);
        try {
            (new PdoCurrencyDropdownQuery($executePdo))->findById(1);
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
            (new PdoCurrencyDropdownQuery($fetchPdo))->findById(1);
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
            (new PdoCurrencyDropdownQuery($fetchAllPdo))->listAllForDropdown();
            self::fail('PDO fetchAll throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($fetchAllFailure, $e->getPrevious());
        }
    }
}
