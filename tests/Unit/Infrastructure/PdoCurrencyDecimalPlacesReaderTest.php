<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Infrastructure;

use Maatify\Currency\Infrastructure\Repository\PdoCurrencyDecimalPlacesReader;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Statement-level behaviour of the read contract. The same contract against a
 * real database is covered by tests/admin/Integration/Currency.
 */
#[CoversClass(PdoCurrencyDecimalPlacesReader::class)]
final class PdoCurrencyDecimalPlacesReaderTest extends TestCase
{
    /** @return iterable<string, array{mixed, ?int}> */
    public static function fetched(): iterable
    {
        yield 'two' => ['2', 2];
        yield 'zero' => [0, 0];
        yield 'three' => ['3', 3];
        yield 'null column' => [null, null];
        yield 'no row' => [false, null];
    }

    #[Test]
    #[DataProvider('fetched')]
    public function decimalPlacesForCode_mapsTheFetchedValue(mixed $column, ?int $expected): void
    {
        $reader = new PdoCurrencyDecimalPlacesReader($this->pdoReturning($column, $captured));

        self::assertSame($expected, $reader->decimalPlacesForCode('USD'));
        self::assertSame([':code' => 'USD'], $captured);
    }

    #[Test]
    public function decimalPlacesForCode_normalisesTheCode(): void
    {
        $reader = new PdoCurrencyDecimalPlacesReader($this->pdoReturning('2', $captured));

        $reader->decimalPlacesForCode("  usd \n");

        self::assertSame([':code' => 'USD'], $captured);
    }

    /** @param array<string, string>|null $captured */
    private function pdoReturning(mixed $column, ?array &$captured): PDO
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('execute')->willReturnCallback(static function (?array $params = null) use (&$captured): bool {
            $captured = $params;

            return true;
        });
        $stmt->method('fetchColumn')->willReturn($column);

        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }
}
