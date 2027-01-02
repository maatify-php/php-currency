<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyDropdownItemDTO::class)]
/**
 * Unit coverage for dropdown item nullable exact-language content and JSON shape.
 */
final class CurrencyDropdownItemDTOTest extends TestCase
{
    #[Test]
    public function dropdownItem_carriesDecimalPlaces(): void
    {
        $item = new CurrencyDropdownItemDTO(1, 'Yen', 'JPY', '¥', 1, 0);

        self::assertSame(0, $item->decimalPlaces);
        self::assertSame(0, $item->jsonSerialize()['decimal_places']);
        self::assertNull((new CurrencyDropdownItemDTO(1, 'Yen', 'JPY', '¥', 1))->decimalPlaces);
    }

    #[Test]
    public function dropdownItem_allows_missing_exact_language_content(): void
    {
        $item = new CurrencyDropdownItemDTO(1, null, 'USD', '$', 1, 2, 'fr');

        self::assertFalse($item->hasContent());
        self::assertNull($item->name);
        self::assertSame('fr', $item->languageCode);
        self::assertSame(
            [
                'id' => 1,
                'name' => null,
                'code' => 'USD',
                'symbol' => '$',
                'is_active' => 1,
                'decimal_places' => 2,
                'language_code' => 'fr',
            ],
            $item->jsonSerialize(),
        );
    }
}
