<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyDropdownItemDTO::class)]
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
}
