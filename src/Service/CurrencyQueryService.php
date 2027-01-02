<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Repository\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Repository\CurrencyDropdownQueryInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;

/**
 * Read-side service implementing the consumer contract and the management
 * paginated read contract.
 *
 * Consumer currency reads accept an optional `$languageCode`:
 *   null   → exact unlocalized content identity (`language_code IS NULL`).
 *   string → exact-language content identity (`language_code = $languageCode`).
 * No implicit language fallback is performed; `CurrencyDTO::$name` is null
 * when the exact content row is absent and the Host applies its own policy.
 */
final class CurrencyQueryService implements CurrencyQueryServiceInterface, CurrencyManagementQueryServiceInterface
{
    /**
     * @param CurrencyQueryReaderInterface $reader currency and exact-language content read port
     * @param CurrencyDropdownQueryInterface $dropdownQuery dropdown read port used by the consumer dropdown methods
     * @param CurrencyDecimalPlacesReaderInterface $decimalPlacesReader decimal-places read port used by decimalPlacesForCode()
     */
    public function __construct(
        private readonly CurrencyQueryReaderInterface $reader,
        private readonly CurrencyDropdownQueryInterface $dropdownQuery,
        private readonly CurrencyDecimalPlacesReaderInterface $decimalPlacesReader,
    ) {}

    // ------------------------------------------------------------------ //
    //  Management reads — pagination via maatify/php-persistence
    // ------------------------------------------------------------------ //

    /** {@inheritDoc} */
    public function paginateCurrencies(
        CurrencyListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO {
        return $this->reader->paginateCurrencies($criteria, $pageRequest);
    }

    /** {@inheritDoc} */
    public function paginateContents(
        int $currencyId,
        CurrencyContentListCriteriaDTO $criteria,
        PageRequest $pageRequest,
    ): PageResultDTO {
        $this->assertPositiveId('currencyId', $currencyId);

        return $this->reader->paginateContentsForCurrency($currencyId, $criteria, $pageRequest);
    }

    /** {@inheritDoc} */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
    {
        $this->assertPositiveId('currencyId', $currencyId);
        $this->assertNullableLanguageCode($languageCode);

        return $this->reader->findContent($currencyId, $languageCode);
    }

    /** {@inheritDoc} */
    public function getContentById(int $contentId): ?CurrencyContentDTO
    {
        $this->assertPositiveId('contentId', $contentId);

        return $this->reader->findContentById($contentId);
    }

    // ------------------------------------------------------------------ //
    //  Consumer reads
    // ------------------------------------------------------------------ //

    /** {@inheritDoc} */
    public function activeList(?string $languageCode = null): array
    {
        $this->assertNullableLanguageCode($languageCode);

        return $this->reader->listActiveCurrencies($languageCode);
    }

    /** {@inheritDoc} */
    public function getById(int $id, ?string $languageCode = null): CurrencyDTO
    {
        $this->assertPositiveId('id', $id);
        $this->assertNullableLanguageCode($languageCode);

        $dto = $this->reader->findById($id, $languageCode);
        if ($dto === null) {
            throw CurrencyNotFoundException::withId($id);
        }

        return $dto;
    }

    /** {@inheritDoc} */
    public function getByCode(string $code, ?string $languageCode = null): CurrencyDTO
    {
        $this->assertNullableLanguageCode($languageCode);

        $dto = $this->reader->findByCode($code, $languageCode);
        if ($dto === null) {
            throw CurrencyNotFoundException::withCode($code);
        }

        return $dto;
    }

    // ------------------------------------------------------------------ //
    //  Dropdown reads
    // ------------------------------------------------------------------ //

    /** {@inheritDoc} */
    public function dropdownFindById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        $this->assertPositiveId('id', $id);
        $this->assertNullableLanguageCode($languageCode);

        return $this->dropdownQuery->findById($id, $languageCode);
    }

    /** {@inheritDoc} */
    public function dropdownFindByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        $this->assertNullableLanguageCode($languageCode);

        return $this->dropdownQuery->findByCode($code, $languageCode);
    }

    /** {@inheritDoc} */
    public function dropdownListAll(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        $this->assertNullableLanguageCode($languageCode);

        return $this->dropdownQuery->listAllForDropdown($languageCode);
    }

    /** {@inheritDoc} */
    public function dropdownListActive(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        $this->assertNullableLanguageCode($languageCode);

        return $this->dropdownQuery->listActiveForDropdown($languageCode);
    }

    // ------------------------------------------------------------------ //
    //  Decimal places read
    // ------------------------------------------------------------------ //

    /** {@inheritDoc} */
    public function decimalPlacesForCode(string $code): ?int
    {
        return $this->decimalPlacesReader->decimalPlacesForCode($code);
    }

    // ------------------------------------------------------------------ //
    //  Input validation
    // ------------------------------------------------------------------ //

    private function assertPositiveId(string $field, int $id): void
    {
        if ($id < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier($field, $id);
        }
    }

    private function assertNullableLanguageCode(?string $languageCode): void
    {
        if ($languageCode !== null && trim($languageCode) === '') {
            throw CurrencyInvalidArgumentException::emptyField('languageCode');
        }
    }
}
