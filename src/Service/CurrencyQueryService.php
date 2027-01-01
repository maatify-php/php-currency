<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Repository\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Repository\CurrencyDropdownQueryInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;

/**
 * Read-side service.
 *
 * All public currency read methods accept an optional `$languageCode`:
 *   null   → exact unlocalized content identity (`language_code IS NULL`).
 *   string → exact-language content identity (`language_code = $languageCode`).
 * No implicit language fallback is performed; `CurrencyDTO::$name` is null
 * when the exact content row is absent and the Host applies its own policy.
 */
final class CurrencyQueryService implements CurrencyQueryServiceInterface
{
    public function __construct(
        private readonly CurrencyQueryReaderInterface $reader,
        private readonly CurrencyDropdownQueryInterface $dropdownQuery,
        private readonly CurrencyDecimalPlacesReaderInterface $decimalPlacesReader,
    ) {}

    // ------------------------------------------------------------------ //
    //  Admin
    // ------------------------------------------------------------------ //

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
    ): array {
        return $this->reader->listCurrencies(
            $page,
            $perPage,
            $globalSearch,
            $columnFilters,
            $languageCode,
        );
    }

    // ------------------------------------------------------------------ //
    //  Website
    // ------------------------------------------------------------------ //

    /**
     * @return list<CurrencyDTO>
     */
    public function activeList(?string $languageCode = null): array
    {
        return $this->reader->listActiveCurrencies($languageCode);
    }

    // ------------------------------------------------------------------ //
    //  Single-record
    // ------------------------------------------------------------------ //

    /**
     * @throws CurrencyNotFoundException
     */
    public function getById(int $id, ?string $languageCode = null): CurrencyDTO
    {
        $dto = $this->reader->findById($id, $languageCode);
        if ($dto === null) {
            throw CurrencyNotFoundException::withId($id);
        }

        return $dto;
    }

    /**
     * @throws CurrencyNotFoundException
     */
    public function getByCode(string $code, ?string $languageCode = null): CurrencyDTO
    {
        $dto = $this->reader->findByCode($code, $languageCode);
        if ($dto === null) {
            throw CurrencyNotFoundException::withCode($code);
        }

        return $dto;
    }

    // ------------------------------------------------------------------ //
    //  Content management (admin)
    // ------------------------------------------------------------------ //

    /**
     * Returns the exact content row for `(currencyId, languageCode)`, or null
     * when absent. A null `languageCode` is the unlocalized identity. No
     * fallback to another language is performed.
     */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
    {
        return $this->reader->findContent($currencyId, $languageCode);
    }

    /**
     * Returns one content row by its own identity, or null when absent.
     */
    public function getContentById(int $contentId): ?CurrencyContentDTO
    {
        return $this->reader->findContentById($contentId);
    }

    /**
     * Paginated, searchable, filterable content list for one currency.
     * Returns only stored content rows (unlocalized and/or exact-language);
     * the Host owns language availability and fallback policy.
     *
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
    ): array {
        return $this->reader->listContentsForCurrencyPaginated(
            $currencyId,
            $page,
            $perPage,
            $globalSearch,
            $columnFilters,
        );
    }

    // ------------------------------------------------------------------ //
    //  Dropdown reads
    // ------------------------------------------------------------------ //

    public function dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        return $this->dropdownQuery->findById($id, $languageCode);
    }

    public function dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        return $this->dropdownQuery->findByCode($code, $languageCode);
    }

    public function dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        return $this->dropdownQuery->listAllForDropdown($languageCode);
    }

    public function dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        return $this->dropdownQuery->listActiveForDropdown($languageCode);
    }

    // ------------------------------------------------------------------ //
    //  Decimal places read
    // ------------------------------------------------------------------ //

    public function decimalPlacesForCode(string $code): ?int
    {
        return $this->decimalPlacesReader->decimalPlacesForCode($code);
    }
}
