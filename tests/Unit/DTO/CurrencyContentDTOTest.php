<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\Exception\CurrencyHydrationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyContentDTO::class)]
/**
 * Unit coverage for the stored currency content read-model hydration and JSON shape.
 */
final class CurrencyContentDTOTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function row(): array
    {
        return [
            'id' => '4',
            'currency_id' => '7',
            'language_code' => 'ar',
            'name' => 'دولار أمريكي',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];
    }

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

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidRows(): iterable
    {
        yield 'non-numeric id' => [['id' => 'abc']];
        yield 'zero id' => [['id' => 0]];
        yield 'negative id' => [['id' => '-3']];
        yield 'non-numeric currency_id' => [['currency_id' => ['bad']]];
        yield 'zero currency_id' => [['currency_id' => '0']];
        yield 'non-string language_code' => [['language_code' => 123]];
        yield 'blank language_code' => [['language_code' => '   ']];
        yield 'non-string name' => [['name' => 123]];
        yield 'blank name' => [['name' => '   ']];
        yield 'non-string created_at' => [['created_at' => null]];
        yield 'non-string updated_at' => [['updated_at' => 123]];
        yield 'blank updated_at' => [['updated_at' => '']];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[Test]
    #[DataProvider('invalidRows')]
    public function fromRow_rejectsUnexpectedFieldTypes(array $override): void
    {
        try {
            CurrencyContentDTO::fromRow(array_merge(self::row(), $override));
            self::fail('Malformed row values must raise CurrencyHydrationException.');
        } catch (CurrencyHydrationException $e) {
            self::assertStringContainsString('Stored field', $e->getMessage());
        }
    }
}
