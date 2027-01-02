<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Maatify\Currency\Repository\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use PDO;

/**
 * PDO read adapter for the configured ISO 4217 minor units of a currency.
 *
 * Reads only `maa_currency_currencies.decimal_places`; the result is
 * independent of `is_active`.
 */
final readonly class PdoCurrencyDecimalPlacesReader implements CurrencyDecimalPlacesReaderInterface
{
    /**
     * @param PDO $pdo qualified connection in exception mode on the package schema
     */
    public function __construct(
        private PDO $pdo,
    ) {}

    /**
     * Returns the stored 0..4 decimal places for a normalized currency code, or
     * null when the currency is unknown or the column is NULL.
     *
     * @throws CurrencyPersistenceException when PDO cannot prepare or execute the lookup statement
     * @throws CurrencyHydrationException when the stored decimal_places value is malformed or outside 0..4
     */
    public function decimalPlacesForCode(string $code): ?int
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT `decimal_places` FROM `maa_currency_currencies` WHERE `code` = :code LIMIT 1',
            );
            if ($stmt === false) {
                throw CurrencyPersistenceException::prepareFailed('decimal_places lookup');
            }

            $stmt->execute([':code' => strtoupper(trim($code))]);
            $value = $stmt->fetchColumn();
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

        if ($value === false || $value === null) {
            return null;
        }

        return self::parseDecimalPlaces($value);
    }

    private static function parseDecimalPlaces(mixed $value): int
    {
        if (is_int($value)) {
            $decimalPlaces = $value;
        } elseif (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $value) === 1) {
            $decimalPlaces = (int) $value;
        } else {
            throw CurrencyHydrationException::invalidField('decimal_places');
        }

        if ($decimalPlaces < 0 || $decimalPlaces > 4) {
            throw CurrencyHydrationException::invalidField('decimal_places');
        }

        return $decimalPlaces;
    }
}
