<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;

/**
 * Read contract for currency dropdown queries.
 *
 * Content matching is exact on the requested nullable language code:
 * `null` selects the unlocalized content identity (`language_code IS NULL`)
 * and a non-null value selects that exact language identity. No implicit
 * language fallback is performed and no Host language table is read.
 *
 * PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 * the original `PDOException`.
 */
interface CurrencyDropdownQueryInterface
{
    /**
     * Finds one currency by ID for dropdown usage with exact content matching.
     * Returns null if the currency does not exist.
     */
    public function findById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Finds one currency by code for dropdown usage with exact content matching.
     * Returns null if the currency does not exist.
     */
    public function findByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Returns all currencies for dropdown usage ordered by display_order ASC,
     * then id ASC, with exact content matching.
     */
    public function listAllForDropdown(?string $languageCode = null): CurrencyDropdownCollectionDTO;

    /**
     * Returns active currencies only for dropdown usage ordered by
     * display_order ASC, then id ASC, with exact content matching.
     */
    public function listActiveForDropdown(?string $languageCode = null): CurrencyDropdownCollectionDTO;
}
