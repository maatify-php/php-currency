<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Repository\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Repository\CurrencyWriteScopeInterface;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;

/**
 * Write-side service — enforces domain validation and financial-usage rules
 * before delegating persistence to the command repository.
 *
 * Consumers depend on `CurrencyCommandServiceInterface`; structural currency
 * rows and exact-language content rows are separate contracts. Restricted
 * changes on a financially used currency are refused, and a missing
 * `CurrencyFinancialUsageCheckerInterface` fails closed.
 */
final class CurrencyCommandService implements CurrencyCommandServiceInterface
{
    /**
     * @param CurrencyCommandRepositoryInterface $commandRepo persistence port for structural and content writes
     * @param CurrencyQueryReaderInterface $queryReader read port used for uniqueness and content existence checks
     * @param CurrencyFinancialUsageCheckerInterface|null $usageChecker optional Host financial-usage boundary;
     *        when null, restricted currency changes fail closed
     */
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
     * @throws CurrencyPersistenceException      when persistence fails, including exhausted concurrent deadlock replay
     */
    public function create(CreateCurrencyCommand $command): CurrencyDTO
    {
        $this->assertValidDecimalPlaces($command->decimalPlaces);
        $code = strtoupper($command->code);
        $this->assertCodeIsUnique($code, excludeId: null);

        return $this->commandRepo->create(new CreateCurrencyCommand(
            code: $code,
            symbol: $command->symbol,
            decimalPlaces: $command->decimalPlaces,
            isActive: $command->isActive,
        ));
    }

    /**
     * A null decimalPlaces leaves the stored value untouched.
     *
     * @throws CurrencyNotFoundException
     * @throws CurrencyCodeAlreadyExistsException
     * @throws CurrencyInvalidArgumentException   when decimalPlaces is outside 0..4
     * @throws CurrencyPrecisionLockedException   when a used currency changes code or decimal_places
     * @throws CurrencyPersistenceException       when PDO storage fails
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO
    {
        if ($this->commandRepo instanceof CurrencyWriteScopeInterface) {
            return $this->commandRepo->withLockedCurrency(
                $command->id,
                fn(CurrencyDTO $existing): CurrencyDTO => $this->updateCurrency($command, $existing),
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
            id: $command->id,
            code: $code,
            symbol: $command->symbol,
            isActive: $command->isActive,
            decimalPlaces: $command->decimalPlaces,
        ));
    }

    /**
     * @throws CurrencyNotFoundException
     * @throws CurrencyPersistenceException when PDO storage fails
     */
    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
    {
        if ($this->commandRepo instanceof CurrencyWriteScopeInterface) {
            return $this->commandRepo->withLockedCurrency(
                $command->id,
                fn(): CurrencyDTO => $this->commandRepo->updateStatus($command),
            );
        }
        $this->assertExists($command->id);

        return $this->commandRepo->updateStatus($command);
    }

    /**
     * @throws CurrencyNotFoundException
     * @throws CurrencyInvalidArgumentException  when $newOrder < 1
     * @throws CurrencyPersistenceException      when PDO storage fails
     */
    public function reorder(int $id, int $newOrder): void
    {
        if ($newOrder < 1) {
            throw CurrencyInvalidArgumentException::invalidDisplayOrder($newOrder);
        }

        if (!$this->commandRepo->reorder($id, $newOrder)) {
            throw CurrencyNotFoundException::withId($id);
        }
    }

    // ================================================================== //
    //  Content CRUD
    // ================================================================== //

    /**
     * Creates the unlocalized (null languageCode) or exact-language content
     * row of an existing currency. The Host owns semantic language validation
     * and fallback policy; a duplicate exact identity is refused by the
     * repository with `CurrencyContentAlreadyExistsException`.
     *
     * @throws CurrencyNotFoundException  when the currency does not exist
     * @throws CurrencyPersistenceException when PDO storage fails
     */
    public function createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO
    {
        $this->assertExists($command->currencyId);

        return $this->commandRepo->createContent($command);
    }

    /**
     * Replaces the name of an existing content row.
     *
     * @throws CurrencyContentNotFoundException when the content row does not exist
     * @throws CurrencyPersistenceException when PDO storage fails
     */
    public function updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO
    {
        if ($this->queryReader->findContentById($command->contentId) === null) {
            throw CurrencyContentNotFoundException::withId($command->contentId);
        }

        return $this->commandRepo->updateContent($command);
    }

    /**
     * Deletes an existing content row.
     *
     * @throws CurrencyContentNotFoundException when the content row does not exist
     * @throws CurrencyPersistenceException when PDO storage fails
     */
    public function deleteContent(DeleteCurrencyContentCommand $command): void
    {
        if ($this->queryReader->findContentById($command->contentId) === null) {
            throw CurrencyContentNotFoundException::withId($command->contentId);
        }

        $this->commandRepo->deleteContent($command);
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
            $existing->decimalPlaces,
            $newDecimalPlaces,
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
