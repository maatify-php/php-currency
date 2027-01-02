<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyHydrationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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

    #[Test]
    public function fromRow_serializesTheFullShapeAndReportsContentPresence(): void
    {
        $dto = CurrencyDTO::fromRow(self::row() + [
            'decimal_places' => '2',
            'updated_at' => '2026-01-02 00:00:00',
            'content_language_code' => 'ar',
        ]);

        self::assertTrue($dto->hasContent());
        self::assertSame(
            [
                'id' => 1,
                'code' => 'KWD',
                'symbol' => 'KD',
                'decimal_places' => 2,
                'is_active' => true,
                'display_order' => 5,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => '2026-01-02 00:00:00',
                'name' => 'Kuwaiti Dinar',
                'language_code' => 'ar',
            ],
            $dto->jsonSerialize(),
        );

        $withoutContent = CurrencyDTO::fromRow(array_merge(self::row(), [
            'name' => null,
            'content_language_code' => null,
        ]));
        self::assertFalse($withoutContent->hasContent());
        self::assertNull($withoutContent->name);
        self::assertNull($withoutContent->languageCode);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidRows(): iterable
    {
        yield 'missing id' => [['id' => null]];
        yield 'non-numeric id' => [['id' => 'abc']];
        yield 'zero id' => [['id' => '0']];
        yield 'negative id' => [['id' => '-1']];
        yield 'decimal id' => [['id' => '1.5']];
        yield 'id above unsigned int' => [['id' => '4294967296']];
        yield 'leading-zero id' => [['id' => '01']];
        yield 'boolean id' => [['id' => true]];
        yield 'non-string code' => [['code' => 123]];
        yield 'malformed code' => [['code' => 'US']];
        yield 'blank symbol' => [['symbol' => '   ']];
        yield 'null symbol' => [['symbol' => null]];
        yield 'array is_active' => [['is_active' => ['bad']]];
        yield 'string two is_active' => [['is_active' => '2']];
        yield 'boolean is_active' => [['is_active' => true]];
        yield 'negative display_order' => [['display_order' => '-1']];
        yield 'decimal display_order' => [['display_order' => '5.0']];
        yield 'non-numeric display_order' => [['display_order' => 'x']];
        yield 'blank created_at' => [['created_at' => '  ']];
        yield 'non-string created_at' => [['created_at' => 123]];
        yield 'nonatomic updated_at' => [['updated_at' => 123]];
        yield 'blank updated_at' => [['updated_at' => '']];
        yield 'non-string name' => [['name' => 123]];
        yield 'blank name' => [['name' => '   ']];
        yield 'non-string content_language_code' => [['content_language_code' => 123]];
        yield 'non-numeric decimal_places' => [['decimal_places' => 'abc']];
        yield 'decimal decimal_places' => [['decimal_places' => '2.5']];
        yield 'out-of-range decimal_places' => [['decimal_places' => '5']];
        yield 'negative decimal_places' => [['decimal_places' => '-1']];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[Test]
    #[DataProvider('invalidRows')]
    public function fromRow_rejectsUnexpectedFieldTypes(array $override): void
    {
        try {
            CurrencyDTO::fromRow(array_merge(self::row(), $override));
            self::fail('Malformed row values must raise CurrencyHydrationException.');
        } catch (CurrencyHydrationException $e) {
            self::assertStringContainsString('Stored field', $e->getMessage());
        }
    }
}
