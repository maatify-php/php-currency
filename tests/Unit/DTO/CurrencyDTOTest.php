<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyDTO::class)]
/**
 * Unit coverage for CurrencyDTO row hydration, optional decimal places, and JSON shape.
 */
final class CurrencyDTOTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function row(): array
    {
        return [
            'id' => '1', 'code' => 'KWD', 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD',
            'is_active' => '1', 'display_order' => '5', 'created_at' => '2026-01-01 00:00:00',
        ];
    }

    #[Test]
    public function fromRow_readsDecimalPlaces(): void
    {
        $dto = CurrencyDTO::fromRow(self::row() + ['decimal_places' => '3']);

        self::assertSame(3, $dto->decimalPlaces);
        self::assertSame(3, $dto->jsonSerialize()['decimal_places']);
    }

    #[Test]
    public function fromRow_treatsNullAndMissingAsNotConfigured(): void
    {
        self::assertNull(CurrencyDTO::fromRow(self::row() + ['decimal_places' => null])->decimalPlaces);
        self::assertNull(CurrencyDTO::fromRow(self::row())->decimalPlaces);
        self::assertArrayHasKey('decimal_places', CurrencyDTO::fromRow(self::row())->jsonSerialize());

    }
}
