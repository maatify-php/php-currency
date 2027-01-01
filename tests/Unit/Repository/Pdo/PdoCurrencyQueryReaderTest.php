<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Repository\Pdo;

use Maatify\Currency\Contract\CurrencyLanguageDirectoryInterface;
use Maatify\Currency\DTO\CurrencyLanguageDTO;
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
    public function findTranslation_returns_null_when_the_translation_row_is_absent(): void
    {
        $languages = $this->languages([], new CurrencyLanguageDTO(1, 'en', 'English'));
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow(false), $languages);

        self::assertNull($reader->findTranslation(7, 1));
    }

    #[Test]
    public function findTranslation_enriches_the_row_from_the_host_language_directory(): void
    {
        $row = [
            'id' => 4,
            'language_id' => 1,
            'name' => 'US Dollar',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => null,
        ];
        $languages = $this->languages([], new CurrencyLanguageDTO(1, 'en', 'English'));
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow($row), $languages);

        $dto = $reader->findTranslation(7, 1);

        self::assertNotNull($dto);
        self::assertSame(4, $dto->id);
        self::assertSame(1, $dto->languageId);
        self::assertSame('en', $dto->languageCode);
        self::assertSame('English', $dto->languageName);
        self::assertSame('US Dollar', $dto->translatedName);
        self::assertTrue($dto->hasTranslation());
    }

    #[Test]
    public function findTranslation_returns_null_when_the_host_does_not_know_the_language(): void
    {
        $row = [
            'id' => 4,
            'language_id' => 99,
            'name' => 'Unknown',
            'created_at' => null,
            'updated_at' => null,
        ];
        $languages = $this->languages([], null);
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRow($row), $languages);

        self::assertNull($reader->findTranslation(7, 99));
    }

    #[Test]
    public function listTranslations_merges_active_languages_and_orders_by_language_id(): void
    {
        $translations = [
            ['id' => 4, 'language_id' => 1, 'name' => 'US Dollar', 'created_at' => '2026-01-01', 'updated_at' => null],
        ];
        $languages = $this->languages([
            new CurrencyLanguageDTO(3, 'fr', 'French'),
            new CurrencyLanguageDTO(1, 'ar', 'Arabic'),
            new CurrencyLanguageDTO(2, 'en', 'English'),
        ]);
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRows($translations), $languages);

        $result = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, null, []);

        self::assertSame(3, $result['pagination']['total']);
        self::assertSame(3, $result['pagination']['filtered']);
        self::assertSame([1, 2, 3], array_map(static fn ($dto): int => $dto->languageId, $result['data']));
        self::assertTrue($result['data'][0]->hasTranslation());
        self::assertSame('US Dollar', $result['data'][0]->translatedName);
        self::assertFalse($result['data'][1]->hasTranslation());
        self::assertNull($result['data'][1]->translatedName);
    }

    #[Test]
    public function listTranslations_filters_by_has_translation_and_language_code_and_paginates(): void
    {
        $translations = [
            ['id' => 4, 'language_id' => 1, 'name' => 'US Dollar', 'created_at' => '2026-01-01', 'updated_at' => null],
        ];
        $languages = $this->languages([
            new CurrencyLanguageDTO(1, 'ar', 'Arabic'),
            new CurrencyLanguageDTO(2, 'en', 'English'),
            new CurrencyLanguageDTO(3, 'fr', 'French'),
        ]);
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRows($translations), $languages);

        $translated = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, null, ['has_translation' => '1']);
        self::assertSame(3, $translated['pagination']['total']);
        self::assertSame(1, $translated['pagination']['filtered']);
        self::assertSame([1], array_map(static fn ($dto): int => $dto->languageId, $translated['data']));

        $byCode = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, null, ['language_code' => 'EN']);
        self::assertSame(1, $byCode['pagination']['filtered']);
        self::assertSame([2], array_map(static fn ($dto): int => $dto->languageId, $byCode['data']));

        $secondPage = $reader->listTranslationsForCurrencyPaginated(7, 2, 2, null, []);
        self::assertSame(3, $secondPage['pagination']['filtered']);
        self::assertSame([3], array_map(static fn ($dto): int => $dto->languageId, $secondPage['data']));

        $invalidLanguageId = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, null, ['language_id' => 0]);
        self::assertSame(3, $invalidLanguageId['pagination']['total']);
        self::assertSame(0, $invalidLanguageId['pagination']['filtered']);
        self::assertSame([], $invalidLanguageId['data']);
    }

    #[Test]
    public function listTranslations_searches_language_text(): void
    {
        $translations = [
            ['id' => 4, 'language_id' => 1, 'name' => 'US Dollar', 'created_at' => '2026-01-01', 'updated_at' => null, 'm_global' => 0],
        ];
        $languages = $this->languages([
            new CurrencyLanguageDTO(1, 'ar', 'Arabic'),
            new CurrencyLanguageDTO(2, 'en', 'English'),
        ]);
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRows($translations), $languages);

        $byLanguageName = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, 'English', []);
        self::assertSame(1, $byLanguageName['pagination']['filtered']);
        self::assertSame([2], array_map(static fn ($dto): int => $dto->languageId, $byLanguageName['data']));
    }

    #[Test]
    public function listTranslations_searches_the_translated_name(): void
    {
        $translations = [
            ['id' => 4, 'language_id' => 1, 'name' => 'US Dollar', 'created_at' => '2026-01-01', 'updated_at' => null, 'm_global' => 1],
        ];
        $languages = $this->languages([
            new CurrencyLanguageDTO(1, 'ar', 'Arabic'),
            new CurrencyLanguageDTO(2, 'en', 'English'),
        ]);
        $reader = new PdoCurrencyQueryReader($this->pdoReturningRows($translations), $languages);

        $byTranslatedName = $reader->listTranslationsForCurrencyPaginated(7, 1, 20, 'Dollar', []);
        self::assertSame(1, $byTranslatedName['pagination']['filtered']);
        self::assertSame([1], array_map(static fn ($dto): int => $dto->languageId, $byTranslatedName['data']));
    }

    /**
     * @param list<CurrencyLanguageDTO> $active
     */
    private function languages(array $active, ?CurrencyLanguageDTO $byId = null): CurrencyLanguageDirectoryInterface
    {
        $languages = self::createStub(CurrencyLanguageDirectoryInterface::class);
        $languages->method('listActiveLanguages')->willReturn($active);
        $languages->method('findLanguageById')->willReturn($byId);

        return $languages;
    }

    /**
     * @param array<string, mixed>|false $row
     */
    private function pdoReturningRow(array|false $row): PDO
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetch')->willReturn($row);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function pdoReturningRows(array $rows): PDO
    {
        $stmt = self::createStub(PDOStatement::class);
        $stmt->method('execute')->willReturn(true);
        $stmt->method('fetchAll')->willReturn($rows);

        $pdo = self::createStub(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);

        return $pdo;
    }
}
