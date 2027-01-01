<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyTranslationDTO;

/**
 * Read side — all queries on `maa_currency_currencies` + `maa_currency_currency_translations`.
 *
 * ── Language / COALESCE behaviour (list + lookup) ───────────────────────
 *
 *  $languageId = null
 *      No JOIN. CurrencyDTO::$translatedName is null.
 *
 *  $languageId = int
 *      LEFT JOIN maa_currency_currency_translations ON (currency_id, language_id).
 *      COALESCE(ct.name, c.name) → translatedName is ALWAYS a non-null string.
 *      Call findTranslation() if you need to know whether a real row exists.
 *
 * ── Translation listing (admin) ──────────────────────────────────────────
 *
 *  listTranslationsForCurrencyPaginated() takes the active languages from the Host-provided
 *  `CurrencyLanguageDirectoryInterface` and merges the currency's translation rows by language id, so every
 *  active language is represented, including those without a translation row. The DTO's $translatedName is null
 *  for untranslated languages — callers use this to render "Add translation".
 *  All admin translation queries use the paginated form.
 */
interface CurrencyQueryReaderInterface
{
    // ================================================================== //
    //  Admin list — paginated, searchable, filterable
    // ================================================================== //

    /**
     * @param  array<string, int|string> $columnFilters  Allowed: is_active, code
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
        ?int    $languageId = null,
    ): array;

    // ================================================================== //
    //  Website list — active only, no pagination
    // ================================================================== //

    /** @return list<CurrencyDTO> */
    public function listActiveCurrencies(?int $languageId = null): array;

    // ================================================================== //
    //  Single-record lookups
    // ================================================================== //

    public function findById(int $id, ?int $languageId = null): ?CurrencyDTO;

    public function findByCode(string $code, ?int $languageId = null): ?CurrencyDTO;

    // ================================================================== //
    //  Translation management (admin)
    // ================================================================== //

    /**
     * Returns the translation row enriched with language identity, or null
     * if no translation exists for the given (currency_id, language_id) pair.
     *
     * Two reads: the currency's translation row and the language from the Host-provided
     * `CurrencyLanguageDirectoryInterface`; `null` when there is no translation row or the Host does not know that
     * language id (active or not is not checked). The returned DTO has no null translation fields.
     * Use this to distinguish a real translation from a COALESCE fallback.
     */
    public function findTranslation(int $currencyId, int $languageId): ?CurrencyTranslationDTO;

    /**
     * Returns ALL active languages from the Host-provided `CurrencyLanguageDirectoryInterface` merged by language
     * id with the currency's translation rows. Languages without a translation row have $dto->translatedName === null.
     *
     * Paginated, searchable, filterable — standard admin query pattern.
     *
     * columnFilters supported keys:
     *   language_id      (int)    — exact match
     *   language_code    (string) — LIKE
     *   language_name    (string) — LIKE
     *   name             (string) — LIKE on translated name
     *   has_translation  ('0'|'1') — filter by whether translation row exists
     *
     * @param  array<string, int|string> $columnFilters
     * @return array{
     *     data:       list<CurrencyTranslationDTO>,
     *     pagination: array{
     *         page:     int,
     *         per_page: int,
     *         total:    int,
     *         filtered: int
     *     }
     * }
     */
    public function listTranslationsForCurrencyPaginated(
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
