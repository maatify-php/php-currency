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
 */
interface CurrencyCommandRepositoryInterface
{
    // ================================================================== //
    //  Currency CRUD
    // ================================================================== //

    public function create(CreateCurrencyCommand $command): CurrencyDTO;

    /**
     * Full update of the structural currency row.
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO;

    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO;

    /**
     * Standalone position change — re-sorts all affected rows in one transaction.
     */
    public function reorder(int $id, int $newOrder): void;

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
