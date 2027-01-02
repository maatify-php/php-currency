<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Closure;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Serializes currency validation and its write on the same connection.
 *
 * PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 * the original `PDOException`; exceptions from delegated
 * `maatify/php-persistence` transactions, package-defined domain failures, and
 * Host callback throwables propagate unchanged.
 */
interface CurrencyWriteScopeInterface
{
    /**
     * @param Closure(CurrencyDTO): CurrencyDTO $write
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when package PDO storage fails
     * @throws \PDOException when a Host callback propagates a PDOException unchanged
     */
    public function withLockedCurrency(int $id, Closure $write): CurrencyDTO;
}
