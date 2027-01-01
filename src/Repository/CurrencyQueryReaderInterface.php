<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Read side — currency rows and exact-language currency content rows.
 *
 * ── Exact content matching (no implicit fallback) ───────────────────────
 *
 *  $languageCode = null
 *      Joins `maa_currency_currency_contents` for the exact unlocalized
 *      identity (`language_code IS NULL`). `CurrencyDTO::$name` is null when
 *      the currency has no unlocalized content row.
 *
 *  $languageCode = string
 *      Joins the exact-language content row (`language_code = $languageCode`).
 *      No implicit fallback to another language or to unlocalized content is
 *      performed; `CurrencyDTO::$name` is null when no content row exists for
 *      that exact identity. The Host owns any fallback policy.
 *
 * ── Translation/content identity ─────────────────────────────────────────
 *
 *  Content identity is `(currency_id, language_code)` where `NULL` is the
 *  single unlocalized identity. The Package performs only syntactic/storage
 *  language validation; the Host owns semantic language support and locale
 *  policy. No Host language table is read or joined.
 */
interface CurrencyQueryReaderInterface
{
    // ================================================================== //
    //  Admin list — paginated, searchable, filterable
    // ================================================================== //

    /**
     * @param  array<string, int|string> $columnFilters  Allowed: is_active, code, name, id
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
    public function listCurrencies(
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
        ?string $languageCode = null,
    ): array;

    // ================================================================== //
    //  Website list — active only, no pagination
    // ================================================================== //

    /** @return list<CurrencyDTO> */
    public function listActiveCurrencies(?string $languageCode = null): array;

    // ================================================================== //
    //  Single-record lookups
    // ================================================================== //

    public function findById(int $id, ?string $languageCode = null): ?CurrencyDTO;

    public function findByCode(string $code, ?string $languageCode = null): ?CurrencyDTO;

    // ================================================================== //
    //  Content management (admin)
    // ================================================================== //

    /**
     * Returns the exact content row for `(currencyId, languageCode)`, or null
     * when absent. A null `languageCode` looks up the unlocalized identity.
     * No fallback to another language is performed.
     */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO;

    /**
     * Returns one content row by its own identity, or null when absent.
     */
    public function findContentById(int $contentId): ?CurrencyContentDTO;

    /**
     * Returns the stored content rows of one currency (localized rows plus
     * the unlocalized row when present), ordered with non-null language codes
     * first in ascending order and the unlocalized row last.
     *
     * Column filters supported:
     *   language_code (string) — exact match on a non-null language code
     *   name          (string) — contains match on the content name
     *
     * Global search matches the content name or language code fragment.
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
    public function listContentsForCurrencyPaginated(
        int     $currencyId,
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
    ): array;

    // ================================================================== //
    //  Aggregates needed by the write side
    // ================================================================== //

    public function maxDisplayOrder(): int;
}
