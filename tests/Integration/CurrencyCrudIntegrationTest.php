<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Currency\Service\CurrencyCommandService;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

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
        $content = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        $updated = $this->commands->update(new UpdateCurrencyCommand($currency->id, 'USD', 'US$', true, 2));
        $deactivated = $this->commands->updateStatus(new UpdateCurrencyStatusCommand($currency->id, false));

        self::assertSame('US$', $updated->symbol);
        self::assertFalse($deactivated->isActive);
        self::assertSame('USD', $this->queries->getById($currency->id, null)->code);
        self::assertSame('US Dollar', $this->queries->findContent($currency->id, null)?->name);

        $this->pdo->rollBack();

        try {
            $this->queries->getById($currency->id, null);
            self::fail('Rolled-back currency must not be found.');
        } catch (CurrencyNotFoundException $e) {
            self::assertNotSame('', $e->getMessage());
        }
        self::assertNull($this->queries->findContent($currency->id, null));
    }

    #[Test]
    public function missing_currency_writes_raise_typed_not_found(): void
    {
        $assertNotFound = function (callable $operation, string $message): void {
            try {
                $operation();
                self::fail($message);
            } catch (CurrencyNotFoundException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        };

        $assertNotFound(
            fn() => $this->commands->update(new UpdateCurrencyCommand(999999, 'USD', '$', true, 2)),
            'Updating a missing currency must fail.',
        );
        $assertNotFound(
            fn() => $this->commands->updateStatus(new UpdateCurrencyStatusCommand(999999, false)),
            'Updating status of a missing currency must fail.',
        );
        $assertNotFound(
            fn() => $this->commands->createContent(new CreateCurrencyContentCommand(999999, null, 'Missing')),
            'Creating content for a missing currency must fail.',
        );
    }

    #[Test]
    public function get_by_code_normalizes_input_and_throws_typed_not_found(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));

        self::assertSame($currency->id, $this->queries->getByCode(' usd ')->id);

        try {
            $this->queries->getByCode('ZZZ');
            self::fail('Unknown currency code must fail.');
        } catch (CurrencyNotFoundException $e) {
            self::assertStringContainsString('ZZZ', $e->getMessage());
        }
    }

    #[Test]
    public function duplicate_code_on_update_is_refused_without_changing_the_row(): void
    {
        $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));

        try {
            $this->commands->update(new UpdateCurrencyCommand($eur->id, 'usd', '€', true, 2));
            self::fail('Updating to a code owned by another currency must fail.');
        } catch (CurrencyCodeAlreadyExistsException $e) {
            self::assertStringContainsString('USD', $e->getMessage());
        }

        self::assertSame('EUR', $this->queries->getById($eur->id, null)->code);
    }

    #[Test]
    public function repository_content_write_failures_and_changed_state_outcomes(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));

        try {
            $this->commandRepository->createContent(new CreateCurrencyContentCommand(999999, null, 'Missing'));
            self::fail('Direct content creation for a missing currency must surface the FK failure.');
        } catch (CurrencyPersistenceException $e) {
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }

        $content = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));

        // Repository false is a changed-state outcome, not missing-target proof.
        self::assertFalse($this->commandRepository->updateContent(new UpdateCurrencyContentCommand(999999, 'Missing')));
        self::assertFalse($this->commandRepository->updateContent(new UpdateCurrencyContentCommand($content->id, 'US Dollar')));
        self::assertTrue($this->commandRepository->updateContent(new UpdateCurrencyContentCommand($content->id, 'US Dollar Updated')));
        self::assertFalse($this->commandRepository->updateContent(new UpdateCurrencyContentCommand($content->id, 'US Dollar Updated')));
        self::assertTrue($this->commandRepository->updateContent(new UpdateCurrencyContentCommand($content->id, 'US Dollar')));
        self::assertTrue($this->commandRepository->updateStatus(new UpdateCurrencyStatusCommand($currency->id, false)));
        self::assertFalse($this->commandRepository->updateStatus(new UpdateCurrencyStatusCommand($currency->id, false)));
        self::assertFalse($this->commandRepository->updateStatus(new UpdateCurrencyStatusCommand(999999, false)));
        self::assertFalse($this->commandRepository->deleteContent(new DeleteCurrencyContentCommand(999999)));

        try {
            $this->commandRepository->updateContent(new UpdateCurrencyContentCommand($content->id, str_repeat('X', 51)));
            self::fail('Overlong content name must surface as a persistence failure.');
        } catch (CurrencyPersistenceException $e) {
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }

        self::assertSame('US Dollar', $this->queries->findContent($currency->id, null)?->name);
    }

    #[Test]
    public function failed_locked_update_rolls_back_and_leaves_the_row_unchanged(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $throwingChecker = new class implements CurrencyFinancialUsageCheckerInterface {
            public function isUsedFinancially(int $currencyId, string $currencyCode): bool
            {
                throw new RuntimeException('usage unavailable');
            }
        };
        $commands = new CurrencyCommandService($this->commandRepository, $this->reader, $throwingChecker);

        try {
            $commands->update(new UpdateCurrencyCommand($currency->id, 'USX', 'US$', true, 2));
            self::fail('A throwing usage checker must abort the locked update.');
        } catch (RuntimeException $e) {
            self::assertSame('usage unavailable', $e->getMessage());
        }

        self::assertFalse($this->pdo->inTransaction());
        $current = $this->queries->getById($currency->id, null);
        self::assertSame('USD', $current->code);
        self::assertSame('$', $current->symbol);
    }

    #[Test]
    public function host_callback_pdo_exception_propagates_unchanged_from_locked_update(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $hostFailure = new PDOException('host usage query failed');
        $throwingChecker = new class ($hostFailure) implements CurrencyFinancialUsageCheckerInterface {
            public function __construct(private readonly PDOException $failure) {}

            public function isUsedFinancially(int $currencyId, string $currencyCode): bool
            {
                throw $this->failure;
            }
        };
        $commands = new CurrencyCommandService($this->commandRepository, $this->reader, $throwingChecker);

        try {
            $commands->update(new UpdateCurrencyCommand($currency->id, 'USX', 'US$', true, 2));
            self::fail('A Host callback PDOException must propagate unchanged.');
        } catch (PDOException $e) {
            self::assertSame($hostFailure, $e);
        }

        self::assertFalse($this->pdo->inTransaction());
        $current = $this->queries->getById($currency->id, null);
        self::assertSame('USD', $current->code);
    }

    #[Test]
    public function timestamps_start_null_and_update_after_the_first_write(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        self::assertNull($currency->updatedAt);

        $updated = $this->commands->update(new UpdateCurrencyCommand($currency->id, 'USD', 'US$', true, 2));
        self::assertNotNull($updated->updatedAt);

        $content = $this->commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
        self::assertNull($content->updatedAt);

        $renamed = $this->commands->updateContent(new UpdateCurrencyContentCommand($content->id, 'US Dollar Updated'));
        self::assertNotNull($renamed->updatedAt);
    }

    #[Test]
    public function consumer_and_dropdown_reads_follow_exact_language_and_active_visibility(): void
    {
        $usd = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));
        $jpy = $this->commands->create(new CreateCurrencyCommand('JPY', '¥', 0, false));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, null, 'US Dollar'));
        $this->commands->createContent(new CreateCurrencyContentCommand($usd->id, 'ar', 'دولار أمريكي'));
        $this->commands->createContent(new CreateCurrencyContentCommand($eur->id, null, 'Euro'));
        $this->commands->createContent(new CreateCurrencyContentCommand($eur->id, 'ar', 'يورو'));
        $this->commands->createContent(new CreateCurrencyContentCommand($jpy->id, null, 'Yen'));
        $this->commands->createContent(new CreateCurrencyContentCommand($jpy->id, 'ar', 'ين'));

        $active = $this->queries->activeList('ar');
        self::assertSame(['USD', 'EUR'], array_map(static fn($currency): string => $currency->code, $active));
        self::assertSame(['دولار أمريكي', 'يورو'], array_map(static fn($currency): ?string => $currency->name, $active));

        $byId = $this->queries->dropdownFindById($usd->id, 'ar');
        self::assertNotNull($byId);
        self::assertSame('USD', $byId->code);
        self::assertSame('دولار أمريكي', $byId->name);
        self::assertSame('ar', $byId->languageCode);
        self::assertTrue($byId->hasContent());

        $byCode = $this->queries->dropdownFindByCode(' usd ', 'ar');
        self::assertNotNull($byCode);
        self::assertSame('USD', $byCode->code);
        self::assertSame('دولار أمريكي', $byCode->name);

        $missingLanguage = $this->queries->dropdownFindByCode('USD', 'fr');
        self::assertNotNull($missingLanguage);
        self::assertNull($missingLanguage->name);
        self::assertFalse($missingLanguage->hasContent());

        self::assertNull($this->queries->dropdownFindById(999999, 'ar'));
        self::assertNull($this->queries->dropdownFindByCode('ZZZ', 'ar'));

        $all = $this->queries->dropdownListAll('ar');
        self::assertSame(['USD', 'EUR', 'JPY'], array_map(static fn($item): string => $item->code, $all->items));
        self::assertSame(['دولار أمريكي', 'يورو', 'ين'], array_map(static fn($item): ?string => $item->name, $all->items));

        $activeDropdown = $this->queries->dropdownListActive('ar');
        self::assertSame(['USD', 'EUR'], array_map(static fn($item): string => $item->code, $activeDropdown->items));
    }
}
