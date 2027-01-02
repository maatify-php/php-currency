<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Statement-level behaviour of the read contract.
 */
#[CoversClass(PdoCurrencyDecimalPlacesReader::class)]
final class PdoCurrencyDecimalPlacesReaderTest extends TestCase
{
    /** @return iterable<string, array{mixed, ?int}> */
    public static function validFetched(): iterable
    {
        yield 'two' => ['2', 2];
        yield 'zero int' => [0, 0];
        yield 'zero string' => ['0', 0];
        yield 'three' => ['3', 3];
        yield 'four' => [4, 4];
        yield 'null column' => [null, null];
        yield 'no row' => [false, null];
    }

    #[Test]
    #[DataProvider('validFetched')]
    public function decimalPlacesForCode_maps_valid_fetched_values(mixed $column, ?int $expected): void
    {
        $reader = new PdoCurrencyDecimalPlacesReader($this->pdoReturning($column, $captured));

        self::assertSame($expected, $reader->decimalPlacesForCode('USD'));
        self::assertSame([':code' => 'USD'], $captured);
    }

    /** @return iterable<string, array{mixed}> */
    public static function malformedFetched(): iterable
    {
        yield 'numeric decimal string' => ['2.9'];
        yield 'non-numeric string' => ['abc'];
        yield 'empty string' => [''];
        yield 'leading zero string' => ['02'];
        yield 'out-of-range string' => ['5'];
        yield 'negative int' => [-1];
        yield 'boolean' => [true];
        yield 'array' => [[]];
    }

    #[Test]
    #[DataProvider('malformedFetched')]
    public function decimalPlacesForCode_throws_hydration_failure_for_malformed_values(mixed $column): void
    {
        $reader = new PdoCurrencyDecimalPlacesReader($this->pdoReturning($column, $captured));

        $this->expectException(CurrencyHydrationException::class);

        $reader->decimalPlacesForCode('USD');
    }

    #[Test]
    public function decimalPlacesForCode_normalisesTheCode(): void
    {
        $reader = new PdoCurrencyDecimalPlacesReader($this->pdoReturning('2', $captured));

        $reader->decimalPlacesForCode("  usd \n");

        self::assertSame([':code' => 'USD'], $captured);
    }

    #[Test]
    public function decimalPlacesForCode_throwsPersistenceExceptionWhenPrepareFails(): void
    {
        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn(false);

        $this->expectException(CurrencyPersistenceException::class);
        $this->expectExceptionMessage('PDO::prepare() failed');

        (new PdoCurrencyDecimalPlacesReader($pdo))->decimalPlacesForCode('USD');
    }

    #[Test]
    public function pdo_failures_are_wrapped_and_preserve_previous(): void
    {
        $executeFailure = new \PDOException('execute failed');
        $executeStmt = self::createStub(PDOStatement::class);
        $executeStmt->method('execute')->willThrowException($executeFailure);
        $executePdo = self::createStub(PDO::class);
        $executePdo->method('prepare')->willReturn($executeStmt);
        try {
            (new PdoCurrencyDecimalPlacesReader($executePdo))->decimalPlacesForCode('USD');
            self::fail('PDO execute throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($executeFailure, $e->getPrevious());
        }

        $fetchFailure = new \PDOException('fetch failed');
        $fetchStmt = self::createStub(PDOStatement::class);
        $fetchStmt->method('execute')->willReturn(true);
        $fetchStmt->method('fetchColumn')->willThrowException($fetchFailure);
        $fetchPdo = self::createStub(PDO::class);
        $fetchPdo->method('prepare')->willReturn($fetchStmt);
        try {
            (new PdoCurrencyDecimalPlacesReader($fetchPdo))->decimalPlacesForCode('USD');
            self::fail('PDO fetch throwable must wrap as CurrencyPersistenceException.');
        } catch (CurrencyPersistenceException $e) {
            self::assertSame($fetchFailure, $e->getPrevious());
        }
    }

    /** @param array<string, string>|null $captured */
    private function pdoReturning(mixed $column, ?array &$captured): PDO
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturnCallback(static function (?array $params = null) use (&$captured): bool {
            $captured = $params;

            return true;
        });
        $stmt->method('fetchColumn')->willReturn($column);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }
}
