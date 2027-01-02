<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyContentDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyContentDTO::class)]
/**
 * Unit coverage for the stored currency content read-model hydration and JSON shape.
 */
final class CurrencyContentDTOTest extends TestCase
{
    #[Test]
    public function fromRow_hydrates_unlocalized_and_localized_content(): void
    {
        $localized = CurrencyContentDTO::fromRow([
            'id' => '4',
            'currency_id' => '7',
            'language_code' => 'ar',
            'name' => 'دولار أمريكي',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ]);
        self::assertSame(4, $localized->id);
        self::assertSame(7, $localized->currencyId);
        self::assertSame('ar', $localized->languageCode);
        self::assertSame('دولار أمريكي', $localized->name);
        self::assertSame(
            [
                'id' => 4,
                'currency_id' => 7,
                'language_code' => 'ar',
                'name' => 'دولار أمريكي',
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => null,
            ],
            $localized->jsonSerialize(),
        );

        $unlocalized = CurrencyContentDTO::fromRow([
            'id' => 5,
            'currency_id' => 7,
            'language_code' => null,
            'name' => 'US Dollar',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-02 00:00:00',
        ]);
        self::assertNull($unlocalized->languageCode);
        self::assertSame('US Dollar', $unlocalized->name);
    }
}
