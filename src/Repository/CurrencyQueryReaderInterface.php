<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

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
 * ── Content identity ─────────────────────────────────────────────────────
 *
 *  Content identity is `(currency_id, language_code)` where `NULL` is the
 *  single unlocalized identity. The Package performs only syntactic/storage
 *  language validation; the Host owns semantic language support and locale
 *  policy. No Host language table is read or joined.
 *
 *  PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 *  the original `PDOException`; exceptions from delegated
 *  `maatify/php-persistence` pagination operations propagate unchanged.
 */
interface CurrencyQueryReaderInterface
{
    // ================================================================== //
    //  Management list — paginated through maatify/php-persistence
    // ================================================================== //

    /**
     * Pages the currencies matching the typed criteria through
     * `maatify/php-persistence`'s `PdoPaginator`. The paginator owns page/per-page
     * normalization, total and filtered count orchestration, offset handling,
     * deterministic sorting, and canonical pagination metadata.
     *
     * @return PageResultDTO<CurrencyDTO>
     */
    public function paginateCurrencies(
        CurrencyListCriteriaDTO $criteria,
        PageRequest $request,
    ): PageResultDTO;

    // ================================================================== //
    //  Website list — active only, no pagination
    // ================================================================== //

    /** @return list<CurrencyDTO> */
    public function listActiveCurrencies(?string $languageCode = null): array;

    // ================================================================== //
    //  Single-record lookups
    // ================================================================== //

    /**
     * Finds one currency by id with exact matching of the requested nullable
     * content language identity; returns null when no currency row exists.
     */
    public function findById(int $id, ?string $languageCode = null): ?CurrencyDTO;

    /**
     * Finds one currency by normalized uppercase code with exact matching of
     * the requested nullable content language identity; returns null when no
     * currency row exists.
     */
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
     * Pages the stored content rows of one currency through
     * `maatify/php-persistence`'s `PdoPaginator`, applying the typed criteria.
     *
     * @return PageResultDTO<CurrencyContentDTO>
     */
    public function paginateContentsForCurrency(
        int $currencyId,
        CurrencyContentListCriteriaDTO $criteria,
        PageRequest $request,
    ): PageResultDTO;

    // ================================================================== //
    //  Aggregates needed by the write side
    // ================================================================== //

    /**
     * Returns the highest stored display-order value for the currency scope,
     * or 0 when the table is empty.
     */
    public function maxDisplayOrder(): int;
}
