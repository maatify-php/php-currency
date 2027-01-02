<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use PDOException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Verifies the package tables, unique identities, CHECK constraints, NULL-safe content identity, and internal cascade on real MySQL.
 */
final class SchemaConstraintsIntegrationTest extends CurrencyIntegrationTestCase
{
    #[Test]
    public function schema_creates_exactly_the_two_package_tables(): void
    {
        $rows = $this->pdo->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'maa_currency_%' ORDER BY TABLE_NAME",
        );
        self::assertNotFalse($rows);
        $tables = $rows->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['maa_currency_currencies', 'maa_currency_currency_contents'], $tables);
    }

    #[Test]
    public function currency_code_unique_constraint_is_case_insensitive(): void
    {
        $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currencies` (`code`, `symbol`, `decimal_places`) VALUES ('usd', '$', 2)",
            );
            self::fail('MySQL UNIQUE KEY on code must reject a case-insensitive duplicate.');
        } catch (PDOException $e) {
            self::assertSame('23000', (string) $e->getCode());
            self::assertStringContainsString('1062', $e->getMessage());
        }

        try {
            $this->commandRepository->create(new CreateCurrencyCommand('usd', '$', 2));
            self::fail('Repository create must map duplicate-key 1062 to a typed conflict.');
        } catch (CurrencyCodeAlreadyExistsException $e) {
            self::assertStringContainsString('usd', $e->getMessage());
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }

        $otherId = $this->commandRepository->create(new CreateCurrencyCommand('EUR', '€', 2));
        self::assertGreaterThan(0, $otherId);
        try {
            $this->commandRepository->update(new UpdateCurrencyCommand($otherId, 'usd', '€', true, 2));
            self::fail('Repository update must map duplicate-key 1062 to a typed conflict.');
        } catch (CurrencyCodeAlreadyExistsException $e) {
            self::assertStringContainsString('usd', $e->getMessage());
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }
    }

    #[Test]
    public function database_enforces_decimal_places_and_content_length_boundaries(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('AAA', '$', 4));
        self::assertSame(4, $currency->decimalPlaces);

        $maxName = str_repeat('N', 50);
        $maxLanguage = str_repeat('l', 16);
        $content = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, $maxLanguage, $maxName));
        self::assertSame($maxName, $content->name);
        self::assertSame($maxLanguage, $content->languageCode);

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currencies` (`code`, `symbol`, `decimal_places`) VALUES ('BBB', 'x', -1)",
            );
            self::fail('Negative decimal_places must be rejected by the database.');
        } catch (PDOException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currency_contents` (`currency_id`, `language_code`, `name`) VALUES ({$currency->id}, 'en', '" . str_repeat('N', 51) . "')",
            );
            self::fail('Overlong content name must be rejected by the database.');
        } catch (PDOException $e) {
            self::assertMatchesRegularExpression('/data too long|constraint|check/i', $e->getMessage());
        }

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currency_contents` (`currency_id`, `language_code`, `name`) VALUES ({$currency->id}, '" . str_repeat('l', 17) . "', 'Valid')",
            );
            self::fail('Overlong language_code must be rejected by the database.');
        } catch (PDOException $e) {
            self::assertMatchesRegularExpression('/data too long|constraint|check/i', $e->getMessage());
        }
    }

    #[Test]
    public function content_identity_treats_collation_equivalent_language_with_trailing_space_as_duplicate(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'Arabic'));

        $this->expectException(CurrencyContentAlreadyExistsException::class);
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar ', 'Duplicate'));
    }

    #[Test]
    public function content_identity_enforces_null_scope_and_collation_equivalence(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));

        try {
            $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'Duplicate'));
            self::fail('Duplicate unlocalized content must conflict.');
        } catch (CurrencyContentAlreadyExistsException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }

        $this->expectException(CurrencyContentAlreadyExistsException::class);
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'AR', 'Duplicate case'));
    }

    #[Test]
    public function database_rejects_invalid_decimal_places_and_blank_content_values(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currencies` (`code`, `symbol`, `decimal_places`) VALUES ('XXX', 'x', 5)",
            );
            self::fail('CHECK constraint on decimal_places must reject 5.');
        } catch (PDOException $e) {
            self::assertMatchesRegularExpression('/constraint|check/i', $e->getMessage());
        }

        try {
            $this->pdo->exec(
                "INSERT INTO `maa_currency_currency_contents` (`currency_id`, `language_code`, `name`) VALUES ({$currency->id}, '  ', 'Bad')",
            );
            self::fail('CHECK constraint on language_code must reject whitespace.');
        } catch (PDOException $e) {
            self::assertMatchesRegularExpression('/constraint|check/i', $e->getMessage());
        }

        $this->expectException(PDOException::class);
        $this->pdo->exec(
            "INSERT INTO `maa_currency_currency_contents` (`currency_id`, `language_code`, `name`) VALUES ({$currency->id}, 'en', '  ')",
        );
    }

    #[Test]
    public function deleting_a_currency_cascades_to_its_content_rows(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));

        $this->pdo->exec("DELETE FROM `maa_currency_currencies` WHERE `id` = {$currency->id}");

        self::assertNull($this->queries->findContent($currency->id, null));
        self::assertNull($this->queries->findContent($currency->id, 'ar'));
    }

    #[Test]
    public function updating_a_currency_id_cascades_to_its_content_rows(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));

        $newId = 424242;
        $this->pdo->exec("UPDATE `maa_currency_currencies` SET `id` = {$newId} WHERE `id` = {$currency->id}");

        self::assertNull($this->queries->findContent($currency->id, null));
        $moved = $this->queries->findContent($newId, null);
        self::assertNotNull($moved);
        self::assertSame($newId, $moved->currencyId);
        self::assertSame('US Dollar', $moved->name);
    }
}
