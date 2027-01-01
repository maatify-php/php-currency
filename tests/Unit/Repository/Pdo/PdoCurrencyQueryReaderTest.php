<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdoCurrencyQueryReader::class)]
final class PdoCurrencyQueryReaderTest extends TestCase
{
    #[Test]
    public function findContent_returns_the_exact_content_row(): void
    {
        $row = [
            'id' => 4,
            'currency_id' => 7,
            'language_code' => 'ar',
            'name' => 'دولار أمريكي',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow($row));

        $content = $reader->findContent(7, 'ar');

        self::assertNotNull($content);
        self::assertSame(4, $content->id);
        self::assertSame(7, $content->currencyId);
        self::assertSame('ar', $content->languageCode);
        self::assertSame('دولار أمريكي', $content->name);
    }

    #[Test]
    public function findContent_returns_null_when_the_exact_identity_is_absent(): void
    {
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow(false));

        self::assertNull($reader->findContent(7, 'fr'));
        self::assertNull($reader->findContent(7, null));
    }

    #[Test]
    public function findContentById_returns_the_stored_row_or_null(): void
    {
        $row = [
            'id' => 4,
            'currency_id' => 7,
            'language_code' => null,
            'name' => 'US Dollar',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];

        $found = (new PdoCurrencyQueryReader($this->pdoReturningRow($row)))->findContentById(4);
        self::assertNotNull($found);
        self::assertNull($found->languageCode);
        self::assertSame('US Dollar', $found->name);

        self::assertNull((new PdoCurrencyQueryReader($this->pdoReturningRow(false)))->findContentById(4));
    }

    #[Test]
    public function findById_returns_exact_content_name_and_language_code(): void
    {
        $base = [
            'id' => 7,
            'code' => 'USD',
            'symbol' => '$',
            'is_active' => 1,
            'display_order' => 1,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
            'decimal_places' => 2,
        ];

        $withContent = (new PdoCurrencyQueryReader($this->pdoReturningRow($base + [
            'name' => 'US Dollar',
            'content_language_code' => 'en',
        ])))->findById(7, 'en');
        self::assertNotNull($withContent);
        self::assertSame('US Dollar', $withContent->name);
        self::assertSame('en', $withContent->languageCode);
        self::assertTrue($withContent->hasContent());

        $withoutContent = (new PdoCurrencyQueryReader($this->pdoReturningRow($base + [
            'name' => null,
            'content_language_code' => null,
        ])))->findById(7, 'fr');
        self::assertNotNull($withoutContent);
        self::assertNull($withoutContent->name);
        self::assertFalse($withoutContent->hasContent());
    }

    #[Test]
    public function listContentsForCurrencyPaginated_maps_stored_rows_and_pagination(): void
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $count = 0;
        $stmt->method('fetchColumn')->willReturnCallback(static function () use (&$count): int {
            $count++;

            return $count === 1 ? 2 : 1;
        });
        $stmt->method('fetchAll')->willReturn([
            ['id' => 4, 'currency_id' => 7, 'language_code' => 'ar', 'name' => 'دولار', 'created_at' => '2026-01-01', 'updated_at' => null],
            ['id' => 5, 'currency_id' => 7, 'language_code' => null, 'name' => 'US Dollar', 'created_at' => '2026-01-01', 'updated_at' => null],
        ]);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        $result = (new PdoCurrencyQueryReader($pdo))->listContentsForCurrencyPaginated(7, 1, 20, null, []);

        self::assertSame(1, $result['pagination']['page']);
        self::assertSame(20, $result['pagination']['per_page']);
        self::assertSame(2, $result['pagination']['total']);
        self::assertSame(1, $result['pagination']['filtered']);
        self::assertCount(2, $result['data']);
        self::assertSame(['ar', null], array_map(static fn (CurrencyContentDTO $dto): ?string => $dto->languageCode, $result['data']));
    }

    /**
     * @param array<string, mixed>|false $row
     */
    private function pdoReturningRow(array|false $row): PDO
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('bindValue')->willReturn(true);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn($row);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }
}
