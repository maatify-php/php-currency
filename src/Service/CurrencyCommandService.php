<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\DeleteCurrencyTranslationCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Command\UpsertCurrencyTranslationCommand;
use Maatify\Currency\Contract\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Contract\CurrencyQueryReaderInterface;
use Maatify\Currency\Contract\CurrencyWriteScopeInterface;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyTranslationDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;

/**
 * Write-side service — enforces all business rules before delegating
 * to the command repository.
 *
 * Controllers depend solely on this class and CurrencyQueryService.
 */
final class CurrencyCommandService
{
    public function __construct(
        private readonly CurrencyCommandRepositoryInterface $commandRepo,
        private readonly CurrencyQueryReaderInterface       $queryReader,
        private readonly ?CurrencyFinancialUsageCheckerInterface $usageChecker = null,
    ) {}

    // ================================================================== //
    //  Currency CRUD
    // ================================================================== //

    /**
     * @throws CurrencyCodeAlreadyExistsException
     * @throws CurrencyInvalidArgumentException  when decimalPlaces is outside 0..4
     */
    public function create(CreateCurrencyCommand $command): CurrencyDTO
    {
        $this->assertValidDecimalPlaces($command->decimalPlaces);
        $code = strtoupper($command->code);
        $this->assertCodeIsUnique($code, excludeId: null);

        // display_order = 0 means "append to end".
        // The repository handles auto-assignment atomically via an INSERT … SELECT
        // MAX subquery, so no race condition between reading MAX and inserting.
        return $this->commandRepo->create(new CreateCurrencyCommand(
            code:         $code,
            name:         $command->name,
            symbol:       $command->symbol,
            decimalPlaces: $command->decimalPlaces,
            isActive:     $command->isActive,
        ));
    }

    /**
     * A null decimalPlaces leaves the stored value untouched.
     *
     * @throws CurrencyNotFoundException
     * @throws CurrencyCodeAlreadyExistsException
     * @throws CurrencyInvalidArgumentException   when decimalPlaces is outside 0..4
     * @throws CurrencyPrecisionLockedException   when a used currency changes code or decimal_places
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO
    {
        if ($this->commandRepo instanceof CurrencyWriteScopeInterface) {
            return $this->commandRepo->withLockedCurrency(
                $command->id,
                fn (CurrencyDTO $existing): CurrencyDTO => $this->updateCurrency($command, $existing),
            );
        }
        $existing = $this->queryReader->findById($command->id);
        if ($existing === null) {
            throw CurrencyNotFoundException::withId($command->id);
        }

        return $this->updateCurrency($command, $existing);
    }

    private function updateCurrency(UpdateCurrencyCommand $command, CurrencyDTO $existing): CurrencyDTO
    {
        if ($command->decimalPlaces !== null) {
            $this->assertValidDecimalPlaces($command->decimalPlaces);
        }

        $code = strtoupper($command->code);
        $this->assertCodeIsUnique($code, excludeId: $command->id);
        $this->assertRestrictedChangesAllowed($existing, $code, $command->decimalPlaces);

        return $this->commandRepo->update(new UpdateCurrencyCommand(
            id:           $command->id,
            code:         $code,
            name:         $command->name,
            symbol:       $command->symbol,
            isActive:     $command->isActive,
            decimalPlaces: $command->decimalPlaces,
        ));
    }

    /**
     * @throws CurrencyNotFoundException
     */
    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
    {
        if ($this->commandRepo instanceof CurrencyWriteScopeInterface) {
            return $this->commandRepo->withLockedCurrency(
                $command->id,
                fn (): CurrencyDTO => $this->commandRepo->updateStatus($command),
            );
        }
        $this->assertExists($command->id);

        return $this->commandRepo->updateStatus($command);
    }

    /**
     * @throws CurrencyNotFoundException
     * @throws \InvalidArgumentException  when $newOrder < 1
     */
    public function reorder(int $id, int $newOrder): void
    {
        if ($newOrder < 1) {
            throw new \InvalidArgumentException(
                sprintf('display_order must be >= 1, got %d.', $newOrder),
            );
        }

        $this->assertExists($id);

        $this->commandRepo->reorder($id, $newOrder);
    }

    // ================================================================== //
    //  Translation CRUD
    // ================================================================== //

    /**
     * Saves (creates or updates) the localised name for a currency.
     *
     * @throws CurrencyNotFoundException  when the currency does not exist
     */
    public function upsertTranslation(UpsertCurrencyTranslationCommand $command): CurrencyTranslationDTO
    {
        $this->assertExists($command->currencyId);

        return $this->commandRepo->upsertTranslation($command);
    }

    /**
     * Removes the localised name for a (currency, language) pair.
     * After deletion, queries automatically return the COALESCE base-name fallback.
     *
     * @throws CurrencyNotFoundException  when the currency does not exist
     */
    public function deleteTranslation(DeleteCurrencyTranslationCommand $command): void
    {
        $this->assertExists($command->currencyId);

        $this->commandRepo->deleteTranslation($command);
    }

    // ================================================================== //
    //  Private guards
    // ================================================================== //

    private function assertValidDecimalPlaces(int $decimalPlaces): void
    {
        if ($decimalPlaces < 0 || $decimalPlaces > 4) {
            throw CurrencyInvalidArgumentException::invalidDecimalPlaces($decimalPlaces);
        }
    }

    /**
     * Changing the code, or moving decimal_places from one value to another,
     * is refused once the currency is used financially. First-time setup
     * (NULL -> value) is always allowed. A missing usage checker fails closed.
     *
     * The PDO writer keeps the currency row locked while the Host checks usage.
     *
     * @throws CurrencyPrecisionLockedException
     */
    private function assertRestrictedChangesAllowed(CurrencyDTO $existing, string $newCode, ?int $newDecimalPlaces): void
    {
        $codeChanged = $newCode !== $existing->code;
        $precisionChanged = $newDecimalPlaces !== null
            && $existing->decimalPlaces !== null
            && $newDecimalPlaces !== $existing->decimalPlaces;

        if (!$codeChanged && !$precisionChanged) {
            return;
        }

        $used = $this->usageChecker === null
            || $this->usageChecker->isUsedFinancially($existing->id, $existing->code);

        if (!$used) {
            return;
        }

        if ($codeChanged) {
            throw CurrencyPrecisionLockedException::codeChange($existing->code);
        }

        throw CurrencyPrecisionLockedException::decimalPlacesChange(
            $existing->code,
            (int) $existing->decimalPlaces,
            (int) $newDecimalPlaces,
        );
    }

    /**
     * @throws CurrencyNotFoundException
     */
    private function assertExists(int $id): void
    {
        if ($this->queryReader->findById($id) === null) {
            throw CurrencyNotFoundException::withId($id);
        }
    }

    /**
     * @throws CurrencyCodeAlreadyExistsException
     */
    private function assertCodeIsUnique(string $code, ?int $excludeId): void
    {
        $existing = $this->queryReader->findByCode($code);

        if ($existing === null) {
            return;
        }

        // Allow updating a row with its own existing code
        if ($excludeId !== null && $existing->id === $excludeId) {
            return;
        }

        throw CurrencyCodeAlreadyExistsException::withCode($code);
    }
}
