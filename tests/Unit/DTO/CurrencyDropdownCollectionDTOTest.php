<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyDropdownCollectionDTO::class)]
/**
 * Unit coverage for the immutable dropdown collection iteration and JSON shape.
 */
final class CurrencyDropdownCollectionDTOTest extends TestCase
{
    #[Test]
    public function empty_collection_reports_empty_iteration_and_json(): void
    {
        $collection = new CurrencyDropdownCollectionDTO([]);

        self::assertTrue($collection->isEmpty());
        self::assertSame([], $collection->jsonSerialize());
        self::assertSame([], iterator_to_array($collection));
    }

    #[Test]
    public function collection_preserves_order_for_iteration_and_json(): void
    {
        $first = new CurrencyDropdownItemDTO(1, 'Yen', 'JPY', '¥', 1, 0, 'en');
        $second = new CurrencyDropdownItemDTO(2, null, 'USD', '$', 1, 2, 'fr');
        $collection = new CurrencyDropdownCollectionDTO([$first, $second]);

        self::assertFalse($collection->isEmpty());
        self::assertSame([$first, $second], iterator_to_array($collection));
        self::assertSame([$first->jsonSerialize(), $second->jsonSerialize()], $collection->jsonSerialize());
    }
}
