<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\Exception\CurrencyHydrationException;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\PhpPersistence\Pagination\Config\PaginationConfig;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\Criteria\PdoPaginationQueryDescriptor;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use Maatify\PhpPersistence\Pagination\Enum\SortDirectionEnum;
use Maatify\PhpPersistence\Pagination\Repository\PdoPaginator;
use Maatify\PhpPersistence\Pagination\ValueObject\SortWhitelist;
use PDO;
use PDOStatement;

/**
 * PDO read adapter for the package-owned currency and content tables.
 *
 * Content matching is exact on the requested nullable language code; the
 * Package performs no implicit language fallback and never reads a Host
 * language table. Paginated management reads delegate reusable mechanics to
 * `maatify/php-persistence`'s `PdoPaginator`.
 */
final class PdoCurrencyQueryReader implements CurrencyQueryReaderInterface
{
    private const CURRENCY_TABLE = 'maa_currency_currencies';
    private const CONTENT_TABLE = 'maa_currency_currency_contents';

    /**
     * @param PDO $pdo qualified connection in exception mode on the package schema
     */
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    // ================================================================== //
    //  Management list — paginated through maatify/php-persistence
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * @return PageResultDTO<CurrencyDTO>
     */
    public function paginateCurrencies(
        CurrencyListCriteriaDTO $criteria,
        PageRequest $request,
    ): PageResultDTO {
        [$whereSql, $filterParams] = $this->currencyWhere($criteria);

        $joinSql = 'LEFT JOIN `' . self::CONTENT_TABLE . '` ct
            ON ct.`currency_id` = c.`id` AND ct.`language_code` <=> :content_language_join';

        $filteredParams = ['content_language_join' => $criteria->languageCode] + $filterParams;
        $dataParams = $filteredParams + ['content_language_select' => $criteria->languageCode];

        $query = new PdoPaginationQueryDescriptor(
            totalSql: 'SELECT COUNT(*) FROM `' . self::CURRENCY_TABLE . '`',
            totalParams: [],
            filteredCountSql: 'SELECT COUNT(*)
                FROM `' . self::CURRENCY_TABLE . '` c
                ' . $joinSql . '
                ' . $whereSql,
            filteredCountParams: $filteredParams,
            dataSql: 'SELECT c.`id`, c.`code`, c.`symbol`, c.`decimal_places`, c.`is_active`,
                    c.`display_order`, c.`created_at`, c.`updated_at`, ct.`name` AS `name`,
                    :content_language_select AS `content_language_code`
                FROM `' . self::CURRENCY_TABLE . '` c
                ' . $joinSql . '
                ' . $whereSql,
            dataParams: $dataParams,
        );

        try {
            return (new PdoPaginator())->paginate(
                $this->pdo,
                $query,
                $request,
                $this->currencyPaginationConfig(),
                CurrencyDTO::fromRow(...),
            );
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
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
            static fn(array $row): CurrencyDTO => CurrencyDTO::fromRow($row),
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

    /**
     * {@inheritDoc}
     *
     * @return PageResultDTO<CurrencyContentDTO>
     */
    public function paginateContentsForCurrency(
        int $currencyId,
        CurrencyContentListCriteriaDTO $criteria,
        PageRequest $request,
    ): PageResultDTO {
        $conditions = ['cc.`currency_id` = :currency_id'];
        $params = ['currency_id' => $currencyId];

        if ($criteria->languageCode !== null) {
            $conditions[] = 'cc.`language_code` = :filter_language_code';
            $params['filter_language_code'] = $criteria->languageCode;
        }

        if ($criteria->name !== null) {
            $conditions[] = 'cc.`name` LIKE :name';
            $params['name'] = '%' . $this->escapeLike(trim($criteria->name)) . '%';
        }

        if ($criteria->search !== null) {
            $term = '%' . $this->escapeLike(trim($criteria->search)) . '%';
            $conditions[] = '(cc.`name` LIKE :text_name OR cc.`language_code` LIKE :text_language)';
            $params['text_name'] = $term;
            $params['text_language'] = $term;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $conditions);

        $query = new PdoPaginationQueryDescriptor(
            totalSql: 'SELECT COUNT(*) FROM `' . self::CONTENT_TABLE . '` cc WHERE cc.`currency_id` = :currency_id',
            totalParams: ['currency_id' => $currencyId],
            filteredCountSql: 'SELECT COUNT(*) FROM `' . self::CONTENT_TABLE . '` cc ' . $whereSql,
            filteredCountParams: $params,
            dataSql: 'SELECT cc.`id`, cc.`currency_id`, cc.`language_code`, cc.`name`,
                    cc.`created_at`, cc.`updated_at`
                FROM `' . self::CONTENT_TABLE . '` cc
                ' . $whereSql,
            dataParams: $params,
        );

        try {
            return (new PdoPaginator())->paginate(
                $this->pdo,
                $query,
                $request,
                $this->contentPaginationConfig(),
                CurrencyContentDTO::fromRow(...),
            );
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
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
    //  Private — criteria and pagination configuration
    // ================================================================== //

    /**
     * @return array{0: string, 1: array<string, string|int|null>}
     */
    private function currencyWhere(CurrencyListCriteriaDTO $criteria): array
    {
        $where = [];
        $params = [];

        if ($criteria->search !== null) {
            $term = '%' . $this->escapeLike(trim($criteria->search)) . '%';
            $where[] = '(c.`code` LIKE :global_text_code OR ct.`name` LIKE :global_text_name)';
            $params['global_text_code'] = $term;
            $params['global_text_name'] = $term;
        }

        if ($criteria->isActive !== null) {
            $where[] = 'c.`is_active` = :is_active';
            $params['is_active'] = $criteria->isActive ? 1 : 0;
        }

        if ($criteria->code !== null) {
            $where[] = 'c.`code` = :code';
            $params['code'] = strtoupper(trim($criteria->code));
        }

        if ($criteria->name !== null) {
            $where[] = 'ct.`name` LIKE :name';
            $params['name'] = '%' . $this->escapeLike(trim($criteria->name)) . '%';
        }

        if ($criteria->id !== null) {
            $where[] = 'c.`id` = :id';
            $params['id'] = $criteria->id;
        }

        return [$where === [] ? '' : 'WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * Pagination shape for management currency pages: default display_order
     * ascending with an id ascending tie-breaker, allowed sort keys, and
     * 1..200 page-size bounds with default 20.
     */
    private function currencyPaginationConfig(): PaginationConfig
    {
        return new PaginationConfig(
            sortWhitelist: new SortWhitelist([
                'id' => 'c.id',
                'code' => 'c.code',
                'symbol' => 'c.symbol',
                'display_order' => 'c.display_order',
                'name' => 'ct.name',
                'is_active' => 'c.is_active',
            ]),
            defaultSortBy: 'display_order',
            defaultSortDirection: SortDirectionEnum::Asc,
            tieBreakerSortBy: 'id',
            tieBreakerDirection: SortDirectionEnum::Asc,
            defaultPerPage: 20,
            minPerPage: 1,
            maxPerPage: 200,
        );
    }

    /**
     * Pagination shape for management content pages: default id ascending with
     * an id tie-breaker, allowed id/language_code/name sort keys, and 1..200
     * page-size bounds with default 20.
     */
    private function contentPaginationConfig(): PaginationConfig
    {
        return new PaginationConfig(
            sortWhitelist: new SortWhitelist([
                'id' => 'cc.id',
                'language_code' => 'cc.language_code',
                'name' => 'cc.name',
            ]),
            defaultSortBy: 'id',
            defaultSortDirection: SortDirectionEnum::Asc,
            tieBreakerSortBy: 'id',
            tieBreakerDirection: SortDirectionEnum::Asc,
            defaultPerPage: 20,
            minPerPage: 1,
            maxPerPage: 200,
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
        try {
            $stmt = $this->pdo->prepare($sql);
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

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
        try {
            foreach ($params as $key => $value) {
                $type = $value === null ? PDO::PARAM_NULL : (is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
                $stmt->bindValue($key, $value, $type);
            }
            $stmt->execute();
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchAssoc(PDOStatement $stmt): ?array
    {
        try {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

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
        try {
            /** @var list<array<string, mixed>> $rows */
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

        return $rows;
    }

    /**
     * @param array<string, int|string|null> $params
     */
    private function scalarInt(string $sql, array $params = []): int
    {
        $stmt = $this->prepareOrFail($sql);
        $this->executeWithParams($stmt, $params);

        try {
            $val = $stmt->fetchColumn();
        } catch (\PDOException $e) {
            throw CurrencyPersistenceException::fromPdoException($e);
        }

        if (is_int($val)) {
            $int = $val;
        } elseif (is_string($val) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $val) === 1) {
            $int = (int) $val;
        } else {
            throw CurrencyHydrationException::invalidField('display_order');
        }

        if ($int < 0 || $int > 4294967295) {
            throw CurrencyHydrationException::invalidField('display_order');
        }

        return $int;
    }
}
