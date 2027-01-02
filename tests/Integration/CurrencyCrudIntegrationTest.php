<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Exercises structural/content CRUD, typed failures, financial protection, status visibility, and Host transaction rollback on real MySQL.
 */
final class CurrencyCrudIntegrationTest extends CurrencyIntegrationTestCase
{
    #[Test]
    public function currency_and_content_crud_preserve_exact_language_identity(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('usd', '$', 2));
        self::assertSame('USD', $currency->code);
        self::assertSame(1, $currency->displayOrder);
        self::assertNull($currency->name);

        $base = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        $arabic = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));
        self::assertNull($base->languageCode);
        self::assertSame('ar', $arabic->languageCode);

        self::assertSame('US Dollar', $this->queries->getById($currency->id, null)->name);
        self::assertSame('دولار أمريكي', $this->queries->getById($currency->id, 'ar')->name);
        self::assertNull($this->queries->getById($currency->id, 'fr')->name);
        self::assertNull($this->queries->findContent($currency->id, 'fr'));

        $renamed = $this->commands->updateContent(new UpdateCurrencyContentCommand($arabic->id, 'دولار'));
        self::assertSame('دولار', $renamed->name);
        self::assertSame('ar', $renamed->languageCode);

        $this->commands->deleteContent(new DeleteCurrencyContentCommand($base->id));
        self::assertNull($this->queries->findContent($currency->id, null));

        $this->expectException(CurrencyContentNotFoundException::class);
        $this->commands->deleteContent(new DeleteCurrencyContentCommand($base->id));
    }

    #[Test]
    public function duplicate_content_and_missing_content_are_typed_failures(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));

        try {
            $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'Again'));
            self::fail('Duplicate NULL identity must conflict.');
        } catch (CurrencyContentAlreadyExistsException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        $this->expectException(CurrencyContentNotFoundException::class);
        $this->commands->updateContent(new UpdateCurrencyContentCommand(999999, 'Missing'));
    }

    #[Test]
    public function financial_usage_protection_locks_code_and_configured_precision_changes(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $usedCommands = $this->serviceWithUsageChecker(true);

        try {
            $usedCommands->update(new UpdateCurrencyCommand($currency->id, 'USX', '$', true, 2));
            self::fail('Code change on a used currency must be refused.');
        } catch (CurrencyPrecisionLockedException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        try {
            $usedCommands->update(new UpdateCurrencyCommand($currency->id, 'USD', '$', true, 3));
            self::fail('Precision value-to-value change on a used currency must be refused.');
        } catch (CurrencyPrecisionLockedException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        $allowed = $usedCommands->update(new UpdateCurrencyCommand($currency->id, 'USD', 'US$', true, 2));
        self::assertSame('US$', $allowed->symbol);

        // First-time setup from an unconfigured NULL value is allowed even when used.
        $this->pdo->exec("UPDATE `maa_currency_currencies` SET `decimal_places` = NULL WHERE `id` = {$currency->id}");
        $configured = $usedCommands->update(new UpdateCurrencyCommand($currency->id, 'USD', 'US$', true, 2));
        self::assertSame(2, $configured->decimalPlaces);

        // Missing checker fails closed for restricted changes.
        $this->expectException(CurrencyPrecisionLockedException::class);
        $this->serviceWithoutUsageChecker()->update(new UpdateCurrencyCommand($currency->id, 'USX', 'US$', true, 2));
    }

    #[Test]
    public function status_update_controls_visibility_but_not_exact_lookup_or_precision(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار'));

        $updated = $this->commands->updateStatus(new UpdateCurrencyStatusCommand($currency->id, false));
        self::assertFalse($updated->isActive);
        self::assertSame([], $this->queries->activeList(null));
        self::assertSame('USD', $this->queries->getById($currency->id, 'ar')->code);
        self::assertSame(2, $this->queries->decimalPlacesForCode('usd'));
    }

    #[Test]
    public function caller_owned_transaction_is_joined_and_rolled_back_by_host(): void
    {
        $this->pdo->beginTransaction();
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        self::assertSame('USD', $this->queries->getById($currency->id, null)->code);

        $this->pdo->rollBack();

        try {
            $this->queries->getById($currency->id, null);
            self::fail('Rolled-back currency must not be found.');
        } catch (CurrencyNotFoundException $e) {
            self::assertNotSame('', $e->getMessage());
        }
    }
}
