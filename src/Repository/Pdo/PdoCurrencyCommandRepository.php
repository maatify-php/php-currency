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
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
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
    public function create(CreateCurrencyCommand $command): int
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
            return (new PdoTransactionRunner($this->pdo, maxDeadlockRetries: 3))->run(function () use ($command): int {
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

                $currencyId = $this->lastInsertIdOrFail();
                if ($this->queryReader->findById($currencyId) === null) {
                    throw CurrencyNotFoundException::withId($currencyId);
                }

                return $currencyId;
            });
        } catch (\PDOException $e) {
            // MySQL driver code 1062: the UNIQUE KEY on `code` fired.
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyCodeAlreadyExistsException::withCode($command->code, $e);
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
    public function update(UpdateCurrencyCommand $command): bool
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

            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyCodeAlreadyExistsException::withCode($command->code, $e);
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    // ================================================================== //
    //  UPDATE STATUS
    // ================================================================== //

    /** {@inheritDoc} */
    public function updateStatus(UpdateCurrencyStatusCommand $command): bool
    {
        try {
            $stmt = $this->prepareOrFail(
                'UPDATE `' . self::CURRENCY_TABLE . '` SET `is_active` = :is_active WHERE `id` = :id',
            );
            $stmt->execute([
                ':is_active' => $command->isActive ? 1 : 0,
                ':id'        => $command->id,
            ]);

            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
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
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    // ================================================================== //
    //  CONTENT — CREATE
    // ================================================================== //

    /** {@inheritDoc} */
    public function createContent(CreateCurrencyContentCommand $command): int
    {
        try {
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

            $stmt->execute();

            $contentId = $this->lastInsertIdOrFail();
            if ($this->queryReader->findContentById($contentId) === null) {
                throw CurrencyContentNotFoundException::withId($contentId);
            }

            return $contentId;
        } catch (\PDOException $e) {
            if ($this->isDuplicateKeyError($e)) {
                throw CurrencyContentAlreadyExistsException::for($command->currencyId, $command->languageCode, $e);
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    // ================================================================== //
    //  CONTENT — UPDATE
    // ================================================================== //

    /** {@inheritDoc} */
    public function updateContent(UpdateCurrencyContentCommand $command): bool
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

            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    // ================================================================== //
    //  CONTENT — DELETE
    // ================================================================== //

    /** {@inheritDoc} */
    public function deleteContent(DeleteCurrencyContentCommand $command): bool
    {
        try {
            $stmt = $this->prepareOrFail(
                'DELETE FROM `' . self::CONTENT_TABLE . '` WHERE `id` = :id',
            );
            $stmt->execute([':id' => $command->contentId]);

            return $stmt->rowCount() > 0;
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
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
        $hostState = new class {
            public ?\PDOException $throwable = null;
        };

        try {
            return (new PdoTransactionRunner($this->pdo))->run(
                function () use ($id, $write, $hostState): CurrencyDTO {
                    $existing = $this->fetchDtoOrFail($id, lock: true);

                    try {
                        return $write($existing);
                    } catch (\PDOException $e) {
                        $hostState->throwable = $e;

                        throw $e;
                    }
                },
            );
        } catch (\PDOException $e) {
            if ($hostState->throwable === $e) {
                throw $e;
            }
            throw CurrencyPersistenceException::fromPdoException($e);
        }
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

    /**
     * Reads and validates the generated auto-increment identity immediately
     * after a successful INSERT. The schema uses `INT UNSIGNED`, so the valid
     * documented identity range is 1..4294967295.
     */
    private function lastInsertIdOrFail(): int
    {
        $raw = $this->pdo->lastInsertId();
        if ($raw === false || preg_match('/\A[1-9][0-9]{0,9}\z/', $raw) !== 1) {
            throw CurrencyPersistenceException::invalidCreatedIdentity();
        }

        $id = (int) $raw;
        if ($id < 1 || $id > 4294967295) {
            throw CurrencyPersistenceException::invalidCreatedIdentity();
        }

        return $id;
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
     * Returns true only for documented MySQL duplicate-key evidence:
     * SQLSTATE 23000 with driver code 1062 from `PDOException::$errorInfo`.
     *
     * The schema gives each table one non-primary UNIQUE constraint:
     * `uq_maa_currency_currencies_code` on currencies and
     * `uq_maa_currency_currency_contents_identity` on content rows.
     */
    private function isDuplicateKeyError(\PDOException $e): bool
    {
        $errorInfo = $e->errorInfo;
        if (!is_array($errorInfo)) {
            return false;
        }

        return ($errorInfo[0] ?? null) === '23000'
               && in_array($errorInfo[1] ?? null, [1062, '1062'], true);
    }
}
