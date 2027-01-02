<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Criteria;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use PHPUnit\Framework\Attributes\CoversClass;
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
