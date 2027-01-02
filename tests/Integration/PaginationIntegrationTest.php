<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use PHPUnit\Framework\Attributes\Test;

/**
 * Verifies management criteria, counts, sorting, page normalization, and content pagination through the shared paginator on real MySQL.
 */
final class PaginationIntegrationTest extends CurrencyIntegrationTestCase
{
    #[Test]
    public function paginate_currencies_applies_criteria_counts_sorting_and_normalization(): void
    {
        $this->seedCurrencies();

        $defaultPage = $this->queries->paginateCurrencies(new CurrencyListCriteriaDTO(), new PageRequest());
        self::assertSame(4, $defaultPage->total);
        self::assertSame(4, $defaultPage->filtered);
        self::assertSame(1, $defaultPage->page);
        self::assertSame(20, $defaultPage->perPage);
        self::assertSame('display_order', $defaultPage->sortBy);
        self::assertSame('ASC', $defaultPage->sortDirection->value);
        self::assertSame(['USD', 'EUR', 'GBP', 'JPY'], array_map(static fn($dto): string => $dto->code, $defaultPage->data));
        self::assertSame('US Dollar', $defaultPage->data[0]->name);

        $arabicSearch = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(languageCode: 'ar', search: 'USD'),
            new PageRequest(),
        );
        self::assertSame(4, $arabicSearch->total);
        self::assertSame(1, $arabicSearch->filtered);
        self::assertSame('USD', $arabicSearch->data[0]->code);
        self::assertSame('دولار أمريكي', $arabicSearch->data[0]->name);

        $missingLanguage = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(languageCode: 'fr', isActive: true),
            new PageRequest(),
        );
        self::assertSame(3, $missingLanguage->filtered);
        foreach ($missingLanguage->data as $dto) {
            self::assertNull($dto->name);
            self::assertSame('fr', $dto->languageCode);
        }

        $sortedPage = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(),
            new PageRequest(page: 2, perPage: 2, sortBy: 'code', sortDirection: 'ASC'),
        );
        self::assertSame(2, $sortedPage->page);
        self::assertSame(2, $sortedPage->perPage);
        self::assertSame(2, $sortedPage->totalPages);
        self::assertTrue($sortedPage->hasPrevious);
        self::assertFalse($sortedPage->hasNext);
        self::assertSame(['JPY', 'USD'], array_map(static fn($dto): string => $dto->code, $sortedPage->data));

        $inactive = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(isActive: false),
            new PageRequest(),
        );
        self::assertSame(1, $inactive->filtered);
        self::assertSame('JPY', $inactive->data[0]->code);

        $byCode = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(code: 'usd'),
            new PageRequest(),
        );
        self::assertSame(1, $byCode->filtered);
        self::assertSame('USD', $byCode->data[0]->code);

        $usdId = $this->queries->getByCode('USD')->id;
        $byId = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(id: $usdId),
            new PageRequest(),
        );
        self::assertSame(1, $byId->filtered);
        self::assertSame('USD', $byId->data[0]->code);
        self::assertSame($usdId, $byId->data[0]->id);

        $byName = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(name: 'Dollar', languageCode: null),
            new PageRequest(),
        );
        self::assertSame(1, $byName->filtered);
        self::assertSame('USD', $byName->data[0]->code);

        $normalized = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(),
            new PageRequest(page: 99, perPage: 999),
        );
        self::assertSame(1, $normalized->page);
        self::assertSame(200, $normalized->perPage);

        $fallbackSort = $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(),
            new PageRequest(sortBy: 'not_allowed'),
        );
        self::assertSame('display_order', $fallbackSort->sortBy);
    }

    #[Test]
    public function paginate_contents_filters_sorts_paginates_and_falls_back_for_unknown_sort(): void
    {
        $usd = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, 'ar', 'دولار أمريكي'));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, 'en', 'US Dollar EN'));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, 'fr', 'Dollar US'));
        $this->commands->createContent(new CreateCurrencyContentCommand($eur->id, null, 'Euro'));

        $all = $this->queries->paginateContents($usd->id, new CurrencyContentListCriteriaDTO(), new PageRequest());
        self::assertSame(4, $all->total);
        self::assertSame(4, $all->filtered);
        self::assertSame('id', $all->sortBy);
        self::assertCount(4, $all->data);

        $byLanguage = $this->queries->paginateContents(
            $usd->id,
            new CurrencyContentListCriteriaDTO(languageCode: 'ar'),
            new PageRequest(),
        );
        self::assertSame(4, $byLanguage->total);
        self::assertSame(1, $byLanguage->filtered);
        self::assertSame('ar', $byLanguage->data[0]->languageCode);

        $byName = $this->queries->paginateContents(
            $usd->id,
            new CurrencyContentListCriteriaDTO(name: 'Dollar'),
            new PageRequest(page: 1, perPage: 2, sortBy: 'name', sortDirection: 'ASC'),
        );
        self::assertSame(3, $byName->filtered);
        self::assertSame(2, $byName->totalPages);
        self::assertTrue($byName->hasNext);

        $bySearch = $this->queries->paginateContents(
            $usd->id,
            new CurrencyContentListCriteriaDTO(search: 'EN'),
            new PageRequest(),
        );
        self::assertSame(1, $bySearch->filtered);
        self::assertSame('en', $bySearch->data[0]->languageCode);

        $eurContents = $this->queries->paginateContents(
            $eur->id,
            new CurrencyContentListCriteriaDTO(),
            new PageRequest(),
        );
        self::assertSame(1, $eurContents->total);
        self::assertSame('Euro', $eurContents->data[0]->name);

        $fallbackSort = $this->queries->paginateContents(
            $usd->id,
            new CurrencyContentListCriteriaDTO(),
            new PageRequest(sortBy: 'currency_id'),
        );
        self::assertSame('id', $fallbackSort->sortBy);
    }

    private function seedCurrencies(): void
    {
        $usd = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));
        $gbp = $this->commands->create(new CreateCurrencyCommand('GBP', '£', 2));
        $jpy = $this->commands->create(new CreateCurrencyCommand('JPY', '¥', 0, false));

        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, 'ar', 'دولار أمريكي'));
        $this->commands->createContent(new CreateCurrencyContentCommand($eur->id, null, 'Euro'));
        $this->commands->createContent(new CreateCurrencyContentCommand($eur->id, 'ar', 'يورو'));
        $this->commands->createContent(new CreateCurrencyContentCommand($gbp->id, null, 'Pound'));
        $this->commands->createContent(new CreateCurrencyContentCommand($jpy->id, null, 'Yen'));
        $this->commands->createContent(new CreateCurrencyContentCommand($jpy->id, 'ar', 'ين'));
    }
}
