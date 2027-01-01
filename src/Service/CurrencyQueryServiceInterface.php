<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Public read-side contract for currency, content, dropdown, and decimal-place
 * reads.
 *
 * All currency and content reads accept an exact nullable language code:
 * `null` selects the unlocalized content identity (`language_code IS NULL`),
 * and a non-null value selects the exact language content identity. No
 * implicit fallback is performed; the Host owns fallback and locale policy.
 */
interface CurrencyQueryServiceInterface
{
    /**
     * @param  array<string, int|string> $columnFilters
     * @return array{
     *     data:       list<CurrencyDTO>,
     *     pagination: array{
     *         page:     int,
     *         per_page: int,
     *         total:    int,
     *         filtered: int
     *     }
     * }
     */
    public function paginate(
        int     $page          = 1,
        int     $perPage       = 20,
        ?string $globalSearch  = null,
        array   $columnFilters = [],
        ?string $languageCode  = null,
    ): array;

    /**
     * @return list<CurrencyDTO>
     */
    public function activeList(?string $languageCode = null): array;

    /**
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     */
    public function getById(int $id, ?string $languageCode = null): CurrencyDTO;

    /**
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     */
    public function getByCode(string $code, ?string $languageCode = null): CurrencyDTO;

    /**
     * Returns the exact content row for `(currencyId, languageCode)`, or null
     * when absent. A null language code is the unlocalized identity. No
     * implicit fallback is performed.
     */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO;

    /**
     * Returns one content row by its own identity, or null when absent.
     */
    public function getContentById(int $contentId): ?CurrencyContentDTO;

    /**
     * @param  array<string, int|string> $columnFilters
     * @return array{
     *     data:       list<CurrencyContentDTO>,
     *     pagination: array{
     *         page:     int,
     *         per_page: int,
     *         total:    int,
     *         filtered: int
     *     }
     * }
     */
    public function listContentsPaginated(
        int     $currencyId,
        int     $page          = 1,
        int     $perPage       = 20,
        ?string $globalSearch  = null,
        array   $columnFilters = [],
    ): array;

    /**
     * Finds one currency by id for dropdown usage with exact content matching.
     */
    public function dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Finds one currency by code for dropdown usage with exact content matching.
     */
    public function dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO;

    /**
     * Returns all currencies for dropdown usage ordered by display_order ASC,
     * then id ASC, with exact content matching.
     */
    public function dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO;

    /**
     * Returns active currencies only for dropdown usage ordered by
     * display_order ASC, then id ASC, with exact content matching.
     */
    public function dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO;

    /**
     * Returns the configured decimal places for a currency code, or null when
     * the currency is unknown or not configured. Independent of is_active.
     */
    public function decimalPlacesForCode(string $code): ?int;
}
