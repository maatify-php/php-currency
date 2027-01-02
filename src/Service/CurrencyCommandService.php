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
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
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
     * @throws CurrencyNotFoundException         when the created row cannot be read back
     * @throws CurrencyPersistenceException      when persistence fails, including exhausted concurrent deadlock replay
     */
    public function create(CreateCurrencyCommand $command): CurrencyDTO
    {
        $code = strtoupper($command->code);
        $this->assertCodeIsUnique($code, excludeId: null);

        $currencyId = $this->commandRepo->create(new CreateCurrencyCommand(
            code: $code,
            symbol: $command->symbol,
            decimalPlaces: $command->decimalPlaces,
            isActive: $command->isActive,
        ));

        return $this->readCurrencyOrFail($currencyId);
    }

    /**
     * A null decimalPlaces leaves the stored value untouched.
     *
     * @throws CurrencyNotFoundException
     * @throws CurrencyCodeAlreadyExistsException
     * @throws CurrencyPrecisionLockedException   when a used currency changes code or decimal_places
     * @throws CurrencyPersistenceException       when PDO storage fails
     * @throws \PDOException when a Host-provided usage checker propagates one unchanged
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
        $code = strtoupper($command->code);
        $this->assertCodeIsUnique($code, excludeId: $command->id);
        $this->assertRestrictedChangesAllowed($existing, $code, $command->decimalPlaces);

        // Repository false is a changed-state outcome (unchanged or missing);
        // existence is established by the locked read above or the read-back below.
        $this->commandRepo->update(new UpdateCurrencyCommand(
            id: $command->id,
            code: $code,
            symbol: $command->symbol,
            isActive: $command->isActive,
            decimalPlaces: $command->decimalPlaces,
        ));

        return $this->readCurrencyOrFail($command->id);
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
                function () use ($command): CurrencyDTO {
                    $this->commandRepo->updateStatus($command);

                    return $this->readCurrencyOrFail($command->id);
                },
            );
        }
        $this->assertExists($command->id);
        $this->commandRepo->updateStatus($command);

        return $this->readCurrencyOrFail($command->id);
    }

    /**
     * @throws CurrencyNotFoundException
     * @throws CurrencyInvalidArgumentException  when $id < 1 or $newOrder < 1
     * @throws CurrencyPersistenceException      when PDO storage fails
     */
    public function reorder(int $id, int $newOrder): void
    {
        if ($id < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('id', $id);
        }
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
     * @throws CurrencyContentAlreadyExistsException when the exact content identity already exists
     * @throws CurrencyContentNotFoundException when the inserted row cannot be read back
     * @throws CurrencyPersistenceException when PDO storage fails
     */
    public function createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO
    {
        $this->assertExists($command->currencyId);

        $contentId = $this->commandRepo->createContent($command);

        return $this->readContentOrFail($contentId);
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

        // Repository false is a changed-state outcome (unchanged or missing);
        // the read-back below establishes the persisted row.
        $this->commandRepo->updateContent($command);

        return $this->readContentOrFail($command->contentId);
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

        if (!$this->commandRepo->deleteContent($command)) {
            throw CurrencyContentNotFoundException::withId($command->contentId);
        }
    }

    // ================================================================== //
    //  Private guards
    // ================================================================== //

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
     * Reads back the persisted structural row after a mutation.
     *
     * @throws CurrencyNotFoundException when the row cannot be read back
     */
    private function readCurrencyOrFail(int $id): CurrencyDTO
    {
        $currency = $this->queryReader->findById($id);
        if ($currency === null) {
            throw CurrencyNotFoundException::withId($id);
        }

        return $currency;
    }

    /**
     * Reads back the persisted content row after a mutation.
     *
     * @throws CurrencyContentNotFoundException when the row cannot be read back
     */
    private function readContentOrFail(int $contentId): CurrencyContentDTO
    {
        $content = $this->queryReader->findContentById($contentId);
        if ($content === null) {
            throw CurrencyContentNotFoundException::withId($contentId);
        }

        return $content;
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
