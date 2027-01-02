<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * Thrown when a low-level PDO storage operation fails inside the currency
 * infrastructure layer (PDO prepare/execution/fetch failure), when a created
 * row's generated integer identity cannot be verified, or when an ordering
 * move is reported as undone for an existing target.
 *
 * PDO failures are wrapped at repository boundaries with the original
 * `PDOException` preserved as `previous`. Arbitrary Throwables are not
 * blindly wrapped; shared `maatify/php-persistence` exceptions and Host
 * callback throwables propagate unchanged.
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

    /**
     * Wraps a raw PDO driver failure from the repository storage boundary.
     */
    public static function fromPdoException(\PDOException $e): self
    {
        return new self($e->getMessage(), 0, $e);
    }

    /**
     * Reports that a successful INSERT did not yield a verifiable positive
     * integer identity within the documented identifier range.
     */
    public static function invalidCreatedIdentity(): self
    {
        return new self('The database did not return a valid positive integer identity for the created row.');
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
