<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

/**
 * Read contract for the number of decimal places (ISO 4217 minor units) a
 * currency uses. `maa_currency_currencies.decimal_places` is the single source of truth.
 *
 * Deliberately independent of `is_active`: verifying a historical signature
 * or amount may need a currency that has since been disabled.
 *
 * PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 * the original `PDOException`.
 */
interface CurrencyDecimalPlacesReaderInterface
{
    /**
     * @return int|null 0..4, or null when the currency is unknown or its
     *                  decimal_places has not been configured yet.
     */
    public function decimalPlacesForCode(string $code): ?int;
}
