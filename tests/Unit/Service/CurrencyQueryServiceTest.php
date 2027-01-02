<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Service;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Repository\CurrencyDecimalPlacesReaderInterface;
use Maatify\Currency\Repository\CurrencyDropdownQueryInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Service\CurrencyQueryService;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyQueryService::class)]
/**
 * Unit coverage for query service delegation to reader, dropdown, decimal-places, and pagination contracts.
 */
final class CurrencyQueryServiceTest extends TestCase
{
    #[Test]
    public function dropdown_reads_and_decimal_places_delegate_to_their_contracts(): void
    {
        $item = new CurrencyDropdownItemDTO(1, 'US Dollar', 'USD', '$', 1, 2, 'en');

        $dropdown = self::createStub(CurrencyDropdownQueryInterface::class);
        $dropdown->method('findById')->willReturn($item);
        $dropdown->method('findByCode')->willReturn($item);
        $dropdown->method('listAllForDropdown')->willReturn(new CurrencyDropdownCollectionDTO([$item]));
        $dropdown->method('listActiveForDropdown')->willReturn(new CurrencyDropdownCollectionDTO([$item]));

        $decimalPlaces = self::createStub(CurrencyDecimalPlacesReaderInterface::class);
        $decimalPlaces->method('decimalPlacesForCode')->willReturn(2);

        $service = new CurrencyQueryService(
            self::createStub(CurrencyQueryReaderInterface::class),
            $dropdown,
            $decimalPlaces,
        );

        self::assertSame($item, $service->dropdownFindById(1, 'en'));
        self::assertSame($item, $service->dropdownFindByCode('USD', 'en'));
        self::assertSame([$item], $service->dropdownListAll('en')->items);
        self::assertSame([$item], $service->dropdownListActive('en')->items);
        self::assertSame(2, $service->decimalPlacesForCode('USD'));
    }

    #[Test]
    public function consumer_reads_delegate_and_map_missing_entities_to_typed_not_found(): void
    {
        $dto = new CurrencyDTO(
            7,
            'USD',
            '$',
            true,
            1,
            '2026-01-01 00:00:00',
            null,
            'US Dollar',
            'en',
            2,
        );
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('listActiveCurrencies')->willReturn([$dto]);
        $reader->method('findById')->willReturnCallback(
            static fn(int $id, ?string $languageCode = null): ?CurrencyDTO => $id === 7 ? $dto : null,
        );
        $reader->method('findByCode')->willReturnCallback(
            static fn(string $code, ?string $languageCode = null): ?CurrencyDTO => $code === 'USD' ? $dto : null,
        );

        $service = new CurrencyQueryService(
            $reader,
            self::createStub(CurrencyDropdownQueryInterface::class),
            self::createStub(CurrencyDecimalPlacesReaderInterface::class),
        );

        self::assertSame([$dto], $service->activeList('en'));
        self::assertSame($dto, $service->getById(7, 'en'));
        self::assertSame($dto, $service->getByCode('USD', 'en'));

        try {
            $service->getById(99, 'en');
            self::fail('Missing currency id must raise CurrencyNotFoundException.');
        } catch (CurrencyNotFoundException $e) {
            self::assertStringContainsString('99', $e->getMessage());
        }
        try {
            $service->getByCode('ZZZ', 'en');
            self::fail('Missing currency code must raise CurrencyNotFoundException.');
        } catch (CurrencyNotFoundException $e) {
            self::assertStringContainsString('ZZZ', $e->getMessage());
        }
    }

    #[Test]
    public function content_reads_delegate_to_the_query_reader_with_exact_language(): void
    {
        $content = new CurrencyContentDTO(4, 7, 'ar', 'دولار أمريكي', '2026-01-01 00:00:00', null);
        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('findContent')->willReturn($content);
        $reader->method('findContentById')->willReturn($content);

        $service = new CurrencyQueryService(
            $reader,
            self::createStub(CurrencyDropdownQueryInterface::class),
            self::createStub(CurrencyDecimalPlacesReaderInterface::class),
        );

        self::assertSame($content, $service->findContent(7, 'ar'));
        self::assertSame($content, $service->getContentById(4));
    }

    #[Test]
    public function invalid_ids_and_blank_language_codes_are_rejected_before_delegation(): void
    {
        $reader = self::createMock(CurrencyQueryReaderInterface::class);
        $reader->expects(self::never())->method('findById');
        $reader->expects(self::never())->method('findContent');
        $reader->expects(self::never())->method('findContentById');
        $reader->expects(self::never())->method('paginateContentsForCurrency');
        $reader->expects(self::never())->method('listActiveCurrencies');

        $dropdown = self::createMock(CurrencyDropdownQueryInterface::class);
        $dropdown->expects(self::never())->method('findById');
        $dropdown->expects(self::never())->method('listAllForDropdown');

        $service = new CurrencyQueryService(
            $reader,
            $dropdown,
            self::createStub(CurrencyDecimalPlacesReaderInterface::class),
        );

        $operations = [
            fn() => $service->getById(0, 'en'),
            fn() => $service->getById(1, '   '),
            fn() => $service->activeList(''),
            fn() => $service->findContent(0, 'en'),
            fn() => $service->findContent(1, ' '),
            fn() => $service->getContentById(0),
            fn() => $service->paginateContents(0, new CurrencyContentListCriteriaDTO(), new PageRequest()),
            fn() => $service->dropdownFindById(0, 'en'),
            fn() => $service->dropdownListAll('   '),
        ];

        foreach ($operations as $operation) {
            try {
                $operation();
                self::fail('Invalid query input must raise CurrencyInvalidArgumentException.');
            } catch (CurrencyInvalidArgumentException) {
            }
        }
    }

    #[Test]
    public function management_reads_delegate_to_the_shared_paginator_contract(): void
    {
        $currencyPage = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'display_order', SortDirectionEnum::Asc);
        $contentPage = new PageResultDTO([], 1, 20, 0, 0, 0, false, false, 'id', SortDirectionEnum::Asc);

        $reader = self::createStub(CurrencyQueryReaderInterface::class);
        $reader->method('paginateCurrencies')->willReturn($currencyPage);
        $reader->method('paginateContentsForCurrency')->willReturn($contentPage);

        $service = new CurrencyQueryService(
            $reader,
            self::createStub(CurrencyDropdownQueryInterface::class),
            self::createStub(CurrencyDecimalPlacesReaderInterface::class),
        );

        self::assertSame(
            $currencyPage,
            $service->paginateCurrencies(new CurrencyListCriteriaDTO(languageCode: 'en'), new PageRequest(1, 20)),
        );
        self::assertSame(
            $contentPage,
            $service->paginateContents(7, new CurrencyContentListCriteriaDTO(languageCode: 'ar'), new PageRequest()),
        );
    }
}
