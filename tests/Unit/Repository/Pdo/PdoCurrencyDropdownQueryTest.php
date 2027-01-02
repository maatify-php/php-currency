<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdoCurrencyDropdownQuery::class)]
/**
 * Unit coverage for PDO dropdown exact-language binding, nullable names, and row mapping.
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
    public function listActiveForDropdown_maps_only_valid_rows(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchAll')->willReturn([
            [
                'id' => '1',
                'name' => 'US Dollar',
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
                'is_active' => '1',
            ],
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $collection = (new PdoCurrencyDropdownQuery($pdo))->listActiveForDropdown('en');

        self::assertFalse($collection->isEmpty());
        self::assertCount(2, $collection->items);
        self::assertSame('USD', $collection->items[0]->code);
        self::assertSame('US Dollar', $collection->items[0]->name);
        self::assertNull($collection->items[1]->name);
    }
}
