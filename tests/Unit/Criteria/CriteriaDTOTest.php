<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Criteria;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyListCriteriaDTO::class)]
#[CoversClass(CurrencyContentListCriteriaDTO::class)]
/**
 * Unit coverage for the typed management criteria JSON shape and defaults.
 */
final class CriteriaDTOTest extends TestCase
{
    #[Test]
    public function currency_list_criteria_serialize_defaults_and_populated_fields(): void
    {
        self::assertSame(
            [
                'language_code' => null,
                'search' => null,
                'code' => null,
                'name' => null,
                'is_active' => null,
                'id' => null,
            ],
            (new CurrencyListCriteriaDTO())->jsonSerialize(),
        );

        self::assertSame(
            [
                'language_code' => 'ar',
                'search' => 'USD',
                'code' => 'usd',
                'name' => 'Dollar',
                'is_active' => true,
                'id' => 7,
            ],
            (new CurrencyListCriteriaDTO('ar', 'USD', 'usd', 'Dollar', true, 7))->jsonSerialize(),
        );
    }

    /** @return iterable<string, array{?string, ?string, ?string, ?string, ?bool, ?int}> */
    public static function invalidCurrencyCriteria(): iterable
    {
        yield 'blank language' => ['  ', null, null, null, null, null];
        yield 'blank search' => [null, ' ', null, null, null, null];
        yield 'blank name' => [null, null, null, "\t", null, null];
        yield 'invalid code length' => [null, null, 'US', null, null, null];
        yield 'invalid code characters' => [null, null, 'US1', null, null, null];
        yield 'non-positive id' => [null, null, null, null, null, 0];
    }

    #[Test]
    #[DataProvider('invalidCurrencyCriteria')]
    public function currency_list_criteria_reject_invalid_filter_values(
        ?string $languageCode,
        ?string $search,
        ?string $code,
        ?string $name,
        ?bool $isActive,
        ?int $id,
    ): void {
        $this->expectException(CurrencyInvalidArgumentException::class);

        new CurrencyListCriteriaDTO($languageCode, $search, $code, $name, $isActive, $id);
    }

    /** @return iterable<string, array{?string, ?string, ?string}> */
    public static function invalidContentCriteria(): iterable
    {
        yield 'blank language' => ['  ', null, null];
        yield 'blank name' => [null, ' ', null];
        yield 'blank search' => [null, null, "\t"];
    }

    #[Test]
    #[DataProvider('invalidContentCriteria')]
    public function content_list_criteria_reject_invalid_filter_values(
        ?string $languageCode,
        ?string $name,
        ?string $search,
    ): void {
        $this->expectException(CurrencyInvalidArgumentException::class);

        new CurrencyContentListCriteriaDTO($languageCode, $name, $search);
    }

    #[Test]
    public function content_list_criteria_serialize_defaults_and_populated_fields(): void
    {
        self::assertSame(
            [
                'language_code' => null,
                'name' => null,
                'search' => null,
            ],
            (new CurrencyContentListCriteriaDTO())->jsonSerialize(),
        );

        self::assertSame(
            [
                'language_code' => 'fr',
                'name' => 'Dollar',
                'search' => 'US',
            ],
            (new CurrencyContentListCriteriaDTO('fr', 'Dollar', 'US'))->jsonSerialize(),
        );
    }
}
