<?php

declare(strict_types=1);

namespace Maatify\Currency\Service;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Public write-side contract for currency and currency content orchestration.
 *
 * Structural currency rows and exact-language content rows are separate
 * concepts: `language_code = NULL` is the single unlocalized content identity
 * and a non-null value is an exact language identity. The Host owns semantic
 * language validation, fallback, and locale policy; the Package performs no
 * implicit fallback.
 *
 * Package-defined failures implement `CurrencyExceptionInterface`. PDO storage
 * failures are wrapped in `CurrencyPersistenceException` preserving the
 * original `PDOException`; exceptions from delegated
 * `maatify/php-persistence` operations and Host callbacks propagate unchanged.
 */
interface CurrencyCommandServiceInterface
{
    /**
     * Creates a structural currency row. Names are created separately through
     * `createContent()`.
     *
     * @throws \Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException when the created row cannot be read back
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when persistence fails, including exhausted concurrent deadlock replay
     */
    public function create(CreateCurrencyCommand $command): CurrencyDTO;

    /**
     * Updates a structural currency row. A null decimalPlaces leaves the
     * stored value untouched. Changing code or decimalPlaces on a financially
     * used currency fails closed.
     *
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyPrecisionLockedException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     * @throws \PDOException when a Host-provided usage checker propagates one unchanged
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO;

    /**
     * Updates the active flag of a currency.
     *
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO;

    /**
     * Moves a currency to a new display-order position.
     *
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyInvalidArgumentException when id < 1 or newOrder < 1
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function reorder(int $id, int $newOrder): void;

    /**
     * Creates the exact unlocalized or localized content row of a currency.
     *
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyContentAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyContentNotFoundException when the inserted row cannot be read back
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO;

    /**
     * Replaces the name of an existing content row; currency and language
     * identity are immutable.
     *
     * @throws \Maatify\Currency\Exception\CurrencyContentNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO;

    /**
     * Deletes an existing content row.
     *
     * @throws \Maatify\Currency\Exception\CurrencyContentNotFoundException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function deleteContent(DeleteCurrencyContentCommand $command): void;
}
