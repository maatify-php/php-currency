<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;

/**
 * Write side — structural currency rows and exact-language content rows.
 *
 * Content identity is `(currency_id, language_code)` where a null
 * `language_code` is the single unlocalized identity. The Host owns semantic
 * language validation and locale/fallback policy.
 *
 * PDO storage failures are wrapped in `CurrencyPersistenceException` preserving
 * the original `PDOException`; exceptions from delegated
 * `maatify/php-persistence` operations propagate unchanged.
 */
interface CurrencyCommandRepositoryInterface
{
    // ================================================================== //
    //  Currency CRUD
    // ================================================================== //

    /**
     * Inserts one structural currency row and returns its persisted DTO.
     *
     * Display order is assigned by the persistence Ordering API; a duplicate
     * normalized code raises `CurrencyCodeAlreadyExistsException`.
     */
    public function create(CreateCurrencyCommand $command): CurrencyDTO;

    /**
     * Full update of the structural currency row.
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO;

    /**
     * Updates only the active flag of an existing currency and returns the
     * persisted DTO; a missing row raises `CurrencyNotFoundException`.
     */
    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO;

    /**
     * Standalone position change — delegates movement to
     * `maatify/php-persistence`'s Ordering API (`ScopedOrderingManager::moveWithinScope`).
     *
     * Returns true when the move succeeded or the target is already at the
     * requested/clamped position. Returns false only when the target row does
     * not exist in the configured ordering scope; persistence owns range
     * shifting, clamping, scope locking, transaction/savepoint ownership, and
     * identifier validation.
     */
    public function reorder(int $id, int $newOrder): bool;

    // ================================================================== //
    //  Content CRUD
    // ================================================================== //

    /**
     * Creates one content row for the exact `(currency_id, language_code)`
     * identity. A duplicate identity fails with
     * `CurrencyContentAlreadyExistsException`.
     */
    public function createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO;

    /**
     * Replaces the name of an existing content row. Returns the updated row.
     */
    public function updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO;

    /**
     * Deletes an existing content row by its content id.
     */
    public function deleteContent(DeleteCurrencyContentCommand $command): void;
}
