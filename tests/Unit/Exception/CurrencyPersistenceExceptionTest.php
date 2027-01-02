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

#[CoversClass(CurrencyPersistenceException::class)]
/**
 * Unit coverage for the persistence exception factory messages, error code, and previous preservation.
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

        $ordering = CurrencyPersistenceException::orderingMoveNotApplied(7);
        self::assertStringContainsString('not applied', $ordering->getMessage());
        self::assertStringContainsString('7', $ordering->getMessage());

        $invalidIdentity = CurrencyPersistenceException::invalidCreatedIdentity();
        self::assertStringContainsString('identity', $invalidIdentity->getMessage());
        self::assertSame(ErrorCodeEnum::DATABASE_CONNECTION_FAILED, $invalidIdentity->getErrorCode());

        $pdoFailure = new PDOException('pdo failure');
        $wrappedPdo = CurrencyPersistenceException::fromPdoException($pdoFailure);
        self::assertSame($pdoFailure, $wrappedPdo->getPrevious());
        self::assertSame('pdo failure', $wrappedPdo->getMessage());
        self::assertSame(ErrorCodeEnum::DATABASE_CONNECTION_FAILED, $wrappedPdo->getErrorCode());
    }
}
