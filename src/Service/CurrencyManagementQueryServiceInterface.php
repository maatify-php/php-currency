<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Public management read-side contract for paginated currency/content reads.
 *
 * Pagination mechanics (normalization, total/filtered counts, offset handling,
 * deterministic sorting, and canonical pagination metadata) are delegated to
 * `maatify/php-persistence`'s `Maatify\PhpPersistence\Pagination` API through
 * `PageRequest` and `PageResultDTO`.
 *
 * PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 * the original `PDOException`; exceptions from delegated
 * `maatify/php-persistence` operations propagate unchanged and are not
 * package-defined exceptions.
 */
interface CurrencyManagementQueryServiceInterface
{
    /**
     * Pages the currencies matching the typed criteria.
     *
     * @return PageResultDTO<CurrencyDTO>
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function paginateCurrencies(
        CurrencyListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;

    /**
     * Pages the stored content rows of one currency matching the typed criteria.
     *
     * @return PageResultDTO<CurrencyContentDTO>
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when currencyId < 1
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function paginateContents(
        int $currencyId,
        CurrencyContentListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO;

    /**
     * Returns the exact content row for `(currencyId, languageCode)`, or null
     * when absent. A null language code is the unlocalized identity. No
     * implicit fallback is performed.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when currencyId < 1 or languageCode is blank
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO;

    /**
     * Returns one content row by its own identity, or null when absent.
     *
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when contentId < 1
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function getContentById(int $contentId): ?CurrencyContentDTO;
}
