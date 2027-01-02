<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * Thrown when a low-level persistence operation fails inside the currency
 * infrastructure layer (PDO prepare/execution failure, malformed stored value,
 * unresolved Host-wired dependency, or an undone ordering move settlement).
 *
 * Extends SystemMaatifyException (abstract) directly — the concrete sibling
 * DatabaseConnectionMaatifyException is final and cannot be inherited.
 *
 * Family  : System
 * HTTP    : 500
 * Category: SYSTEM
 * Code    : DATABASE_CONNECTION_FAILED
 */
final class CurrencyPersistenceException extends SystemMaatifyException implements CurrencyExceptionInterface
{
    /** Uses the package's system error category for persistence failures. */
    protected function defaultErrorCode(): ErrorCodeEnum
    {
        return ErrorCodeEnum::DATABASE_CONNECTION_FAILED;
    }

    // ------------------------------------------------------------------ //
    //  Named factory methods
    // ------------------------------------------------------------------ //

    /** Creates the failure for a PDO statement that could not be prepared. */
    public static function prepareFailed(string $sql): self
    {
        return new self(sprintf('PDO::prepare() failed for query: %s', $sql));
    }

    /** Creates the failure for a stored column value whose type violates the row contract. */
    public static function unexpectedColumnType(string $column, int $id): self
    {
        return new self(
            sprintf('Column "%s" for currency id %d has an unexpected type.', $column, $id),
        );
    }

    /** Creates the failure for a Host-wired dependency that does not implement the expected type. */
    public static function containerTypeMismatch(string $expected): self
    {
        return new self(
            sprintf('DI container did not return an instance of %s.', $expected),
        );
    }

    /**
     * Wraps a raw \PDOException that was not handled by domain-specific logic.
     */
    public static function fromPdoException(\PDOException $e): self
    {
        return new self($e->getMessage(), 0, $e);
    }

    /**
     * Wraps any unexpected \Throwable that escaped the infrastructure layer.
     * Only call this after confirming the exception is NOT a CurrencyExceptionInterface.
     */
    public static function fromThrowable(\Throwable $e): self
    {
        return new self($e->getMessage(), 0, $e);
    }

    /**
     * Wraps an ordering move that persistence reported as undone for a target
     * row that still exists in the ordering scope.
     */
    public static function orderingMoveNotApplied(int $id): self
    {
        return new self(sprintf('Currency ordering move was not applied for currency id %d.', $id));
    }
}
