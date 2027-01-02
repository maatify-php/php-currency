<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Closure;
use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyExceptionInterface;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\Repository\CurrencyWriteScopeInterface;
use Maatify\PhpPersistence\Ordering\Config\ScopedOrderingConfig;
use Maatify\PhpPersistence\Ordering\Repository\ScopedOrderingManager;
use Maatify\PhpPersistence\Transaction\Repository\PdoTransactionRunner;
use PDO;
use PDOStatement;
use Throwable;

/**
 * PDO repository for structural currency rows and exact-language content rows.
 *
 * SQL stays in this adapter; ordering and transaction mechanics are delegated
 * to `maatify/php-persistence`. Creation and reorder use the persistence
 * Ordering API, and the repository joins a caller-owned transaction when one
 * is active.
 */
final readonly class PdoCurrencyCommandRepository implements CurrencyCommandRepositoryInterface, CurrencyWriteScopeInterface
{
    private const CURRENCY_TABLE = 'maa_currency_currencies';
    private const CONTENT_TABLE = 'maa_currency_currency_contents';

    /**
     * @param PDO $pdo qualified connection in exception mode on the package schema
     * @param CurrencyQueryReaderInterface $queryReader injected for content read-back and
     *        existence checks of the package tables
     * @param ScopedOrderingManager $orderingManager persistence ordering collaborator
     */
    public function __construct(
        private PDO                          $pdo,
        private CurrencyQueryReaderInterface $queryReader,
        private ScopedOrderingManager $orderingManager = new ScopedOrderingManager(),
    ) {}

    /** {@inheritDoc} */
    public function create(CreateCurrencyCommand $command): CurrencyDTO
    {
        /*
         * display_order is owned by the maatify/php-persistence Ordering API.
         * The locking next-position read runs inside a persistence-owned
         * transaction (or joins a caller-owned one) and the insert is committed
         * with that transaction. Owned transactions use the persistence deadlock
         * replay for the locking-read contention; caller-owned transactions are
         * never replayed and their deadlock/lock-timeout boundary stays with the Host.
         */
        try {
            return (new PdoTransactionRunner($this->pdo, maxDeadlockRetries: 3))->run(function () use ($command): CurrencyDTO {
                $displayOrder = $this->orderingManager->getNextPositionForUpdate(
                    $this->pdo,
                    $this->orderingConfig(),
                    null,
                );

                $stmt = $this->prepareOrFail(
                    'INSERT INTO `' . self::CURRENCY_TABLE . '`
                         (`code`, `symbol`, `decimal_places`, `is_active`, `display_order`)
                     VALUES
                         (:code, :symbol, :decimal_places, :is_active, :display_order)',
                );

                // strtoupper is intentionally repeated here — the repository must not
                // assume callers always go through CurrencyCommandService.
                $params = [
                    ':code'           => strtoupper($command->code),
                    ':symbol'         => $command->symbol,
                    ':decimal_places' => $command->decimalPlaces,
                    ':is_active'      => $command->isActive ? 1 : 0,
                    ':display_order'  => $displayOrder,
                ];

                $stmt->execute($params);

                return $this->fetchDtoOrFail((int) $this->pdo->lastInsertId());
            });
        } catch (\PDOException $e) {
            // MySQL error 1062: Duplicate entry — the UNIQUE KEY on `code` fired.
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyCodeAlreadyExistsException::withCode($command->code);
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    // ================================================================== //
    //  UPDATE (structural full replace)
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * display_order is intentionally not updated here. Ordering changes must go
     * through reorder(), which delegates to ScopedOrderingManager.
     */
    public function update(UpdateCurrencyCommand $command): CurrencyDTO
    {
        try {
            $stmt = $this->prepareOrFail(
                'UPDATE `' . self::CURRENCY_TABLE . '`
                 SET `code`           = :code,
                     `symbol`         = :symbol,
                     `decimal_places` = COALESCE(:decimal_places, `decimal_places`),
                     `is_active`      = :is_active
                 WHERE `id` = :id',
            );
            $stmt->execute([
                ':code'           => strtoupper($command->code),
                ':symbol'         => $command->symbol,
                ':decimal_places' => $command->decimalPlaces,
                ':is_active'      => $command->isActive ? 1 : 0,
                ':id'             => $command->id,
            ]);
        } catch (\PDOException $e) {
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyCodeAlreadyExistsException::withCode($command->code);
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        } catch (Throwable $e) {
            if ($e instanceof CurrencyExceptionInterface) {
                throw $e;
            }
            throw CurrencyPersistenceException::fromThrowable($e);
        }

        return $this->fetchDtoOrFail($command->id);
    }

    // ================================================================== //
    //  UPDATE STATUS
    // ================================================================== //

    /** {@inheritDoc} */
    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
    {
        $stmt = $this->prepareOrFail(
            'UPDATE `' . self::CURRENCY_TABLE . '` SET `is_active` = :is_active WHERE `id` = :id',
        );
        $stmt->execute([
            ':is_active' => $command->isActive ? 1 : 0,
            ':id'        => $command->id,
        ]);

        return $this->fetchDtoOrFail($command->id);
    }

    // ================================================================== //
    //  STANDALONE RE-ORDER
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * Delegates all ordering movement to `maatify/php-persistence`'s
     * `ScopedOrderingManager::moveWithinScope`; the persistence API owns
     * clamping, scope locking, range shifting, transaction/savepoint ownership,
     * and identifier validation. The manager owns the transaction when none is
     * active and joins a caller-owned transaction through an operation-local
     * savepoint without committing or rolling it back.
     */
    public function reorder(int $id, int $newOrder): bool
    {
        try {
            $moved = $this->orderingManager->moveWithinScope(
                $this->pdo,
                $this->orderingConfig(),
                null,
                $id,
                $newOrder,
            );

            if ($moved) {
                return true;
            }

            // Persistence documents false as missing target or an undone
            // zero-row target update. Distinguish the proven missing target so
            // the Service may convert false into its not-found contract only
            // when that fact is established.
            if ($this->orderingManager->rowExistsInScope($this->pdo, $this->orderingConfig(), null, $id)) {
                throw CurrencyPersistenceException::orderingMoveNotApplied($id);
            }

            return false;
        } catch (Throwable $e) {
            if ($e instanceof CurrencyExceptionInterface) {
                throw $e;
            }
            throw CurrencyPersistenceException::fromThrowable($e);
        }
    }

    // ================================================================== //
    //  CONTENT — CREATE
    // ================================================================== //

    /** {@inheritDoc} */
    public function createContent(CreateCurrencyContentCommand $command): CurrencyContentDTO
    {
        $stmt = $this->prepareOrFail(
            'INSERT INTO `' . self::CONTENT_TABLE . '` (`currency_id`, `language_code`, `name`)
             VALUES (:currency_id, :language_code, :name)',
        );

        $stmt->bindValue(':currency_id', $command->currencyId, PDO::PARAM_INT);
        $stmt->bindValue(
            ':language_code',
            $command->languageCode,
            $command->languageCode === null ? PDO::PARAM_NULL : PDO::PARAM_STR,
        );
        $stmt->bindValue(':name', $command->name, PDO::PARAM_STR);

        try {
            $stmt->execute();
        } catch (\PDOException $e) {
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyContentAlreadyExistsException::for($command->currencyId, $command->languageCode);
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        }

        $contentId = (int) $this->pdo->lastInsertId();
        $created = $this->queryReader->findContentById($contentId);
        if ($created === null) {
            throw CurrencyContentNotFoundException::withId($contentId);
        }

        return $created;
    }

    // ================================================================== //
    //  CONTENT — UPDATE
    // ================================================================== //

    /** {@inheritDoc} */
    public function updateContent(UpdateCurrencyContentCommand $command): CurrencyContentDTO
    {
        try {
            $stmt = $this->prepareOrFail(
                'UPDATE `' . self::CONTENT_TABLE . '`
                 SET `name` = :name
                 WHERE `id` = :id',
            );
            $stmt->execute([
                ':name' => $command->name,
                ':id'   => $command->contentId,
            ]);
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

        $updated = $this->queryReader->findContentById($command->contentId);
        if ($updated === null) {
            throw CurrencyContentNotFoundException::withId($command->contentId);
        }

        return $updated;
    }

    // ================================================================== //
    //  CONTENT — DELETE
    // ================================================================== //

    /** {@inheritDoc} */
    public function deleteContent(DeleteCurrencyContentCommand $command): void
    {
        $stmt = $this->prepareOrFail(
            'DELETE FROM `' . self::CONTENT_TABLE . '` WHERE `id` = :id',
        );
        $stmt->execute([':id' => $command->contentId]);
    }

    // ================================================================== //
    //  Private — ordering config
    // ================================================================== //

    /**
     * Builds the trusted persistence ordering configuration for the global
     * currency display-order sequence.
     */
    private function orderingConfig(): ScopedOrderingConfig
    {
        return new ScopedOrderingConfig(
            table: self::CURRENCY_TABLE,
            scopeColumn: null,
            idColumn: 'id',
            orderColumn: 'display_order',
            deletedAtColumn: null,
        );
    }

    // ================================================================== //
    //  Private — DB helpers
    // ================================================================== //

    /** {@inheritDoc} */
    public function withLockedCurrency(int $id, Closure $write): CurrencyDTO
    {
        return (new PdoTransactionRunner($this->pdo))->run(
            fn(): CurrencyDTO => $write($this->fetchDtoOrFail($id, lock: true)),
        );
    }

    /**
     * Reads one structural currency row as a DTO, optionally taking a
     * `FOR UPDATE` lock, and raises `CurrencyNotFoundException` when absent.
     */
    private function fetchDtoOrFail(int $id, bool $lock = false): CurrencyDTO
    {
        $stmt = $this->prepareOrFail(
            'SELECT * FROM `' . self::CURRENCY_TABLE . '` WHERE `id` = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''),
        );
        $stmt->execute([$id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw CurrencyNotFoundException::withId($id);
        }

        /** @var array<string, mixed> $row */
        return CurrencyDTO::fromRow($row);
    }

    private function prepareOrFail(string $sql): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            throw CurrencyPersistenceException::prepareFailed($sql);
        }

        return $stmt;
    }

    /**
     * Returns true when the PDOException is MySQL error 1062 (Duplicate entry).
     */
    private function isDuplicateKeyError(\PDOException $e): bool
    {
        return $e->getCode() === '23000'
               && str_contains($e->getMessage(), '1062');
    }
}
