<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Exception;

use Maatify\Currency\Exception\CurrencyExceptionInterface;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Exceptions\Enum\ErrorCodeEnum;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(CurrencyPersistenceException::class)]
/**
 * Unit coverage for the persistence exception factory messages, error code, and previous chaining.
 */
final class CurrencyPersistenceExceptionTest extends TestCase
{
    #[Test]
    public function factories_keep_messages_error_code_and_previous_exception(): void
    {
        $prepare = CurrencyPersistenceException::prepareFailed('SELECT 1');
        self::assertInstanceOf(CurrencyExceptionInterface::class, $prepare);
        self::assertSame(ErrorCodeEnum::DATABASE_CONNECTION_FAILED, $prepare->getErrorCode());
        self::assertStringContainsString('SELECT 1', $prepare->getMessage());

        $column = CurrencyPersistenceException::unexpectedColumnType('decimal_places', 7);
        self::assertStringContainsString('decimal_places', $column->getMessage());
        self::assertStringContainsString('7', $column->getMessage());

        $container = CurrencyPersistenceException::containerTypeMismatch('ExampleContract');
        self::assertStringContainsString('ExampleContract', $container->getMessage());

        $ordering = CurrencyPersistenceException::orderingMoveNotApplied(7);
        self::assertStringContainsString('not applied', $ordering->getMessage());
        self::assertStringContainsString('7', $ordering->getMessage());

        $pdoFailure = new PDOException('pdo failure');
        $wrappedPdo = CurrencyPersistenceException::fromPdoException($pdoFailure);
        self::assertSame($pdoFailure, $wrappedPdo->getPrevious());
        self::assertSame('pdo failure', $wrappedPdo->getMessage());

        $throwable = new RuntimeException('unexpected');
        $wrappedThrowable = CurrencyPersistenceException::fromThrowable($throwable);
        self::assertSame($throwable, $wrappedThrowable->getPrevious());
        self::assertSame('unexpected', $wrappedThrowable->getMessage());
    }
}
