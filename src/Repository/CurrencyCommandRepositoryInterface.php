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
 * Mutation outcomes are documented per method:
 * - `create()` and `createContent()` return the created row's stable integer
 *   identity, verified from `lastInsertId()` and the persisted row.
 * - `update()`, `updateStatus()`, and `updateContent()` return whether the
 *   UPDATE changed a row (`true` = changed, `false` = no row changed because
 *   the target was missing or the supplied values already matched). A `false`
 *   result is not by itself proof of target absence.
 * - `deleteContent()` returns whether a row was deleted.
 * - `reorder()` returns `false` only when the target is proven missing in the
 *   ordering scope.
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
     * Inserts one structural currency row and returns its generated positive
     * integer identity (`1..4294967295`, the schema's `INT UNSIGNED` range).
     *
     * Display order is assigned by the persistence Ordering API; a duplicate
     * normalized code raises `CurrencyCodeAlreadyExistsException`. The
     * identity is validated from `lastInsertId()` and verified against the
     * persisted row before returning.
     *
     * @return int the created currency row identity
     * @throws \Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyNotFoundException when the inserted row cannot be read back
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails or the generated identity is invalid
     */
    public function create(CreateCurrencyCommand $command): int;

    /**
     * Full update of the structural currency row.
     *
     * Returns `true` when the UPDATE changed the row and `false` when no row
     * changed (missing target or identical stored values). `false` is not proof
     * of target absence; the Service establishes existence separately.
     *
     * @return bool changed-state mutation outcome (never a missing-target result)
     * @throws \Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function update(UpdateCurrencyCommand $command): bool;

    /**
     * Updates only the active flag of an existing currency.
     *
     * Returns `true` when the UPDATE changed the row and `false` when no row
     * changed (missing target or the flag already had the requested value).
     * `false` is not proof of target absence; the Service establishes existence
     * separately.
     *
     * @return bool changed-state mutation outcome (never a missing-target result)
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function updateStatus(UpdateCurrencyStatusCommand $command): bool;

    /**
     * Standalone position change — delegates movement to
     * `maatify/php-persistence`'s Ordering API (`ScopedOrderingManager::moveWithinScope`).
     *
     * Returns true when the move succeeded or the target is already at the
     * requested/clamped position. Returns false only when the target row does
     * not exist in the configured ordering scope; persistence owns range
     * shifting, clamping, scope locking, transaction/savepoint ownership, and
     * identifier validation.
     *
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails or a move is not applied
     */
    public function reorder(int $id, int $newOrder): bool;

    // ================================================================== //
    //  Content CRUD
    // ================================================================== //

    /**
     * Creates one content row for the exact `(currency_id, language_code)`
     * identity and returns its generated positive integer identity
     * (`1..4294967295`, the schema's `INT UNSIGNED` range).
     *
     * A duplicate identity fails with `CurrencyContentAlreadyExistsException`.
     * The identity is validated from `lastInsertId()` and verified against the
     * persisted row before returning.
     *
     * @return int the created content row identity
     * @throws \Maatify\Currency\Exception\CurrencyContentAlreadyExistsException
     * @throws \Maatify\Currency\Exception\CurrencyContentNotFoundException when the inserted row cannot be read back
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails or the generated identity is invalid
     */
    public function createContent(CreateCurrencyContentCommand $command): int;

    /**
     * Replaces the name of an existing content row.
     *
     * Returns `true` when the UPDATE changed the row and `false` when no row
     * changed (missing target or the name already matched). `false` is not
     * proof of target absence; the Service establishes existence separately.
     *
     * @return bool changed-state mutation outcome (never a missing-target result)
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function updateContent(UpdateCurrencyContentCommand $command): bool;

    /**
     * Deletes an existing content row by its content id.
     *
     * Returns `true` when the successful DELETE removed one row and `false`
     * when no row matched the content id.
     *
     * @return bool deletion outcome
     * @throws \Maatify\Currency\Exception\CurrencyPersistenceException when PDO storage fails
     */
    public function deleteContent(DeleteCurrencyContentCommand $command): bool;
}
