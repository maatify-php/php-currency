<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use PDO;
use PDOStatement;

final class PdoCurrencyQueryReader implements CurrencyQueryReaderInterface
{
    private const CURRENCY_TABLE = 'maa_currency_currencies';
    private const CONTENT_TABLE = 'maa_currency_currency_contents';

    /**
     * Currency reads on the package tables (`maa_currency_currencies`,
     * `maa_currency_currency_contents`). Content matching is exact on the
     * requested nullable language code; the Package performs no implicit
     * language fallback and never reads a Host language table.
     */
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    // ================================================================== //
    //  Admin list
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * @param  array<string, int|string> $columnFilters
     * @return array{
     *     data:       list<CurrencyDTO>,
     *     pagination: array{
     *         page:     int,
     *         per_page: int,
     *         total:    int,
     *         filtered: int
     *     }
     * }
     */
    public function listCurrencies(
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
        ?string $languageCode = null,
    ): array {
        $page   = max(1, $page);
        $limit  = max(1, min(200, $perPage));
        $offset = ($page - 1) * $limit;

        [$selectExtra, $join, $joinParams] = $this->contentJoin($languageCode);

        $where  = [];
        $params = $joinParams;

        // ── Global search (code + exact-language content name) ──
        if ($globalSearch !== null && trim($globalSearch) !== '') {
            $where[]                = '(c.`code` LIKE :global_text OR ct.`name` LIKE :global_text)';
            $params[':global_text'] = '%' . $this->escapeLike(trim($globalSearch)) . '%';
        }

        // ── Column filters ─────────────────────────────────────────
        if (isset($columnFilters['is_active'])) {
            $where[]              = 'c.`is_active` = :is_active';
            $params[':is_active'] = (int) $columnFilters['is_active'];
        }

        if (isset($columnFilters['code'])) {
            $where[]        = 'c.`code` = :code';
            $params[':code'] = strtoupper(trim((string) $columnFilters['code']));
        }

        if (isset($columnFilters['name'])) {
            $where[]        = 'ct.`name` LIKE :name';
            $params[':name'] = '%' . $this->escapeLike(trim((string) $columnFilters['name'])) . '%';
        }

        if (isset($columnFilters['id'])) {
            $where[]      = 'c.`id` = :id';
            $params[':id'] = (int) $columnFilters['id'];
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        // ── Total (unfiltered) ─────────────────────────────────────
        $total = $this->scalarInt('SELECT COUNT(*) FROM `' . self::CURRENCY_TABLE . '`');

        // ── Filtered count ─────────────────────────────────────────
        $stmtFiltered = $this->prepareOrFail(
            'SELECT COUNT(*) FROM `' . self::CURRENCY_TABLE . '` AS c ' . $join . ' ' . $whereSql,
        );
        $this->executeWithParams($stmtFiltered, $params);
        $filtered = (int) $stmtFiltered->fetchColumn();

        // ── Data page ──────────────────────────────────────────────
        $stmt = $this->prepareOrFail(
            'SELECT c.*, ' . $selectExtra . '
             FROM `' . self::CURRENCY_TABLE . '` AS c
             ' . $join . '
             ' . $whereSql . '
             ORDER BY c.`display_order` ASC, c.`id` ASC
             LIMIT :limit OFFSET :offset',
        );
        $params[':limit']  = $limit;
        $params[':offset'] = $offset;
        $this->executeWithParams($stmt, $params);

        /** @var list<CurrencyDTO> $data */
        $data = array_map(
            static fn (array $row): CurrencyDTO => CurrencyDTO::fromRow($row),
            $this->fetchAllAssoc($stmt),
        );

        return [
            'data'       => $data,
            'pagination' => [
                'page'     => $page,
                'per_page' => $limit,
                'total'    => $total,
                'filtered' => $filtered,
            ],
        ];
    }

    // ================================================================== //
    //  Website list — active only
    // ================================================================== //

    /** {@inheritDoc} */
    public function listActiveCurrencies(?string $languageCode = null): array
    {
        [$selectExtra, $join, $joinParams] = $this->contentJoin($languageCode);

        $stmt = $this->prepareOrFail(
            'SELECT c.*, ' . $selectExtra . '
             FROM `' . self::CURRENCY_TABLE . '` AS c
             ' . $join . '
             WHERE c.`is_active` = 1
             ORDER BY c.`display_order` ASC, c.`id` ASC',
        );
        $this->executeWithParams($stmt, $joinParams);

        return array_map(
            static fn (array $row): CurrencyDTO => CurrencyDTO::fromRow($row),
            $this->fetchAllAssoc($stmt),
        );
    }

    // ================================================================== //
    //  Single-record lookups
    // ================================================================== //

    /** {@inheritDoc} */
    public function findById(int $id, ?string $languageCode = null): ?CurrencyDTO
    {
        [$selectExtra, $join, $joinParams] = $this->contentJoin($languageCode);

        $stmt = $this->prepareOrFail(
            'SELECT c.*, ' . $selectExtra . '
             FROM `' . self::CURRENCY_TABLE . '` AS c
             ' . $join . '
             WHERE c.`id` = :id
             LIMIT 1',
        );
        $this->executeWithParams($stmt, $joinParams + [':id' => $id]);

        $row = $this->fetchAssoc($stmt);

        return $row === null ? null : CurrencyDTO::fromRow($row);
    }

    /** {@inheritDoc} */
    public function findByCode(string $code, ?string $languageCode = null): ?CurrencyDTO
    {
        [$selectExtra, $join, $joinParams] = $this->contentJoin($languageCode);

        $stmt = $this->prepareOrFail(
            'SELECT c.*, ' . $selectExtra . '
             FROM `' . self::CURRENCY_TABLE . '` AS c
             ' . $join . '
             WHERE c.`code` = :code
             LIMIT 1',
        );
        $params = $joinParams + [':code' => strtoupper(trim($code))];
        $this->executeWithParams($stmt, $params);

        $row = $this->fetchAssoc($stmt);

        return $row === null ? null : CurrencyDTO::fromRow($row);
    }

    // ================================================================== //
    //  Content management (admin)
    // ================================================================== //

    /** {@inheritDoc} */
    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
    {
        $stmt = $this->prepareOrFail(
            'SELECT `id`, `currency_id`, `language_code`, `name`, `created_at`, `updated_at`
             FROM `' . self::CONTENT_TABLE . '`
             WHERE `currency_id` = :currency_id AND `language_code` <=> :language_code
             LIMIT 1',
        );
        $this->executeWithParams($stmt, [
            ':currency_id'   => $currencyId,
            ':language_code' => $languageCode,
        ]);

        $row = $this->fetchAssoc($stmt);

        return $row === null ? null : CurrencyContentDTO::fromRow($row);
    }

    /** {@inheritDoc} */
    public function findContentById(int $contentId): ?CurrencyContentDTO
    {
        $stmt = $this->prepareOrFail(
            'SELECT `id`, `currency_id`, `language_code`, `name`, `created_at`, `updated_at`
             FROM `' . self::CONTENT_TABLE . '`
             WHERE `id` = :id
             LIMIT 1',
        );
        $this->executeWithParams($stmt, [':id' => $contentId]);

        $row = $this->fetchAssoc($stmt);

        return $row === null ? null : CurrencyContentDTO::fromRow($row);
    }

    /** {@inheritDoc} */
    public function listContentsForCurrencyPaginated(
        int     $currencyId,
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
    ): array {
        $page   = max(1, $page);
        $limit  = max(1, min(200, $perPage));
        $offset = ($page - 1) * $limit;

        $params = [':currency_id' => $currencyId];
        $where  = ['`currency_id` = :currency_id'];

        if ($globalSearch !== null && trim($globalSearch) !== '') {
            $where[]                = '(`name` LIKE :global_text OR `language_code` LIKE :global_text)';
            $params[':global_text'] = '%' . $this->escapeLike(trim($globalSearch)) . '%';
        }

        if (isset($columnFilters['language_code'])) {
            $where[]                     = '`language_code` = :filter_language_code';
            $params[':filter_language_code'] = (string) $columnFilters['language_code'];
        }

        if (isset($columnFilters['name'])) {
            $where[]        = '`name` LIKE :name';
            $params[':name'] = '%' . $this->escapeLike(trim((string) $columnFilters['name'])) . '%';
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);

        $total = $this->scalarInt(
            'SELECT COUNT(*) FROM `' . self::CONTENT_TABLE . '` WHERE `currency_id` = :currency_id',
            [':currency_id' => $currencyId],
        );

        $stmtFiltered = $this->prepareOrFail(
            'SELECT COUNT(*) FROM `' . self::CONTENT_TABLE . '` ' . $whereSql,
        );
        $this->executeWithParams($stmtFiltered, $params);
        $filtered = (int) $stmtFiltered->fetchColumn();

        $stmt = $this->prepareOrFail(
            'SELECT `id`, `currency_id`, `language_code`, `name`, `created_at`, `updated_at`
             FROM `' . self::CONTENT_TABLE . '`
             ' . $whereSql . '
             ORDER BY (`language_code` IS NULL) ASC, `language_code` ASC, `id` ASC
             LIMIT :limit OFFSET :offset',
        );
        $params[':limit']  = $limit;
        $params[':offset'] = $offset;
        $this->executeWithParams($stmt, $params);

        $data = [];
        foreach ($this->fetchAllAssoc($stmt) as $row) {
            $data[] = CurrencyContentDTO::fromRow($row);
        }

        return [
            'data'       => $data,
            'pagination' => [
                'page'     => $page,
                'per_page' => $limit,
                'total'    => $total,
                'filtered' => $filtered,
            ],
        ];
    }

    // ================================================================== //
    //  Aggregates
    // ================================================================== //

    /** {@inheritDoc} */
    public function maxDisplayOrder(): int
    {
        return $this->scalarInt(
            'SELECT COALESCE(MAX(`display_order`), 0) FROM `' . self::CURRENCY_TABLE . '`',
        );
    }

    // ================================================================== //
    //  Private — content join builder
    // ================================================================== //

    /**
     * Builds the SELECT fragment + LEFT JOIN for exact-language content.
     *
     * @return array{0: string, 1: string, 2: array<string, string|null>}
     *   [selectExtra, joinClause, bindParams]
     */
    private function contentJoin(?string $languageCode): array
    {
        return [
            'ct.`name` AS `name`, :content_language_select AS `content_language_code`',
            'LEFT JOIN `' . self::CONTENT_TABLE . '` ct ON ct.`currency_id` = c.`id` AND ct.`language_code` <=> :content_language_join',
            [
                ':content_language_select' => $languageCode,
                ':content_language_join'   => $languageCode,
            ],
        ];
    }

    // ================================================================== //
    //  Private — shared utilities
    // ================================================================== //

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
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
     * @param array<string, int|string|null> $params
     */
    private function executeWithParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            $type = $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            $stmt->bindValue($key, $value, $type);
        }
        $stmt->execute();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchAssoc(PDOStatement $stmt): ?array
    {
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        /** @var array<string, mixed> $row */
        return $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchAllAssoc(PDOStatement $stmt): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @param array<string, int|string|null> $params
     */
    private function scalarInt(string $sql, array $params = []): int
    {
        $stmt = $this->prepareOrFail($sql);
        $this->executeWithParams($stmt, $params);
        $val = $stmt->fetchColumn();

        return is_numeric($val) ? (int) $val : 0;
    }
}
