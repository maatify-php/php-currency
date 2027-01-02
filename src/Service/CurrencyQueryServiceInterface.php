<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Public consumer read-side contract for currency reads, dropdown reads, and
 * the decimal-places read.
 *
 * Consumer currency reads accept an exact nullable language code: `null`
 * selects the unlocalized content identity (`language_code IS NULL`), and a
 * non-null value selects the exact language content identity. No implicit
 * fallback is performed; the Host owns fallback and locale policy.
 *
 * Package-defined failures implement `CurrencyExceptionInterface`; invalid
 * non-positive identifiers or blank non-null language codes raise
 * `CurrencyInvalidArgumentException` before any persistence call. PDO storage
 * failures are wrapped in `CurrencyPersistenceException` preserving the
 * original `PDOException`; exceptions from delegated
 * `maatify/php-persistence` operations propagate unchanged.
 */
interface CurrencyQueryServiceInterface
{
    /**
     * Returns active currencies ordered by display_order ASC, id ASC.
     *
     * @return list<CurrencyDTO>
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function activeList(?string $languageCode = null): array;

    /**
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when id < 1 or languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function getById(int $id, ?string $languageCode = null): CurrencyDTO;

    /**
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function getByCode(string $code, ?string $languageCode = null): CurrencyDTO;

    /**
     * Finds one currency by id for dropdown usage with exact content matching.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when id < 1 or languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Finds one currency by code for dropdown usage with exact content matching.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Returns all currencies for dropdown usage ordered by display_order ASC,
     * then id ASC, with exact content matching.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO;

    /**
     * Returns active currencies only for dropdown usage ordered by
     * display_order ASC, then id ASC, with exact content matching.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO;

    /**
     * Returns the configured decimal places for a currency code, or null when
     * the currency is unknown or not configured. Independent of is_active.
     *
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function decimalPlacesForCode(string $code): ?int;
}
