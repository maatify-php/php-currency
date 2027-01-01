<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyTranslationDTO;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\LanguageCore\Management\Criteria\LanguageSearchCriteria;
use Maatify\LanguageCore\Repository\LanguageSearchReaderInterface;
use PDO;
use PDOStatement;

final class PdoCurrencyQueryReader implements CurrencyQueryReaderInterface
{
    /**
     * Currency reads on the package tables (`maa_currency_currencies`, `maa_currency_currency_translations`). The language side of the translation
     * reads (which languages exist, their code and name, the active ones) comes from the LanguageCore package:
     * `$languageSearch` for the paged translation list and for `findTranslation` (`getById`). The reader never
     * reads the package tables; it merges the two sides by language id in PHP and builds every
     * `CurrencyTranslationDTO` through `CurrencyTranslationDTO::fromRow()` with the same keys.
     */
    public function __construct(
        private readonly PDO $pdo,
        private readonly LanguageSearchReaderInterface $languageSearch,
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
        ?int    $languageId = null,
    ): array {
        $page   = max(1, $page);
        $limit  = max(1, min(200, $perPage));
        $offset = ($page - 1) * $limit;

        $where  = [];
        $params = [];

        // ── Global search (code + name only — base table columns) ──
        if ($globalSearch !== null && trim($globalSearch) !== '') {
            $where[]               = '(c.`code` LIKE :global_text OR c.`name` LIKE :global_text)';
            $params['global_text'] = '%' . $this->escapeLike(trim($globalSearch)) . '%';
        }

        // ── Column filters ─────────────────────────────────────────
        if (isset($columnFilters['is_active'])) {
            $where[]               = 'c.`is_active` = :is_active';
            $params['is_active']   = (int) $columnFilters['is_active'];
        }

        if (isset($columnFilters['code'])) {
            $where[]         = 'c.`code` = :code';
            $params['code']  = strtoupper(trim((string) $columnFilters['code']));
        }

        if (isset($columnFilters['name'])) {
            $where[]        = 'c.`name` LIKE :name';
            $params['name'] = '%' . $this->escapeLike(trim((string) $columnFilters['name'])) . '%';
        }

        if (isset($columnFilters['id'])) {
            $where[]      = 'c.`id` = :id';
            $params['id'] = (int) $columnFilters['id'];
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

        // ── Translation JOIN (optional — for display_name only) ────
        [$selectExtra, $join, $joinParams] = $this->buildTranslationJoin($languageId);

        // ── Total (unfiltered) ─────────────────────────────────────
        $total = $this->scalarInt('SELECT COUNT(*) FROM `maa_currency_currencies`');

        // ── Filtered count ─────────────────────────────────────────
        $stmtFiltered = $this->prepareOrFail(
            "SELECT COUNT(*) FROM `maa_currency_currencies` AS c {$whereSql}",
        );
        foreach ($params as $key => $value) {
            $stmtFiltered->bindValue(':' . $key, $value);
        }
        $stmtFiltered->execute();
        $filtered = (int) $stmtFiltered->fetchColumn();

        // ── Data page ──────────────────────────────────────────────
        // Translation JOIN uses positional ?, filters use :named params.
        // Bind join params first (positional), then named filter + pagination params.
        $stmt = $this->prepareOrFail("
            SELECT c.*, {$selectExtra}
            FROM   `maa_currency_currencies` AS c
            {$join}
            {$whereSql}
            ORDER BY c.`display_order` ASC, c.`id` ASC
            LIMIT :limit OFFSET :offset
        ");

        $pos = 1;
        foreach ($joinParams as $v) {
            $stmt->bindValue($pos++, $v, PDO::PARAM_INT);
        }
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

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
    //  Website list
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * @return list<CurrencyDTO>
     */
    public function listActiveCurrencies(?int $languageId = null): array
    {
        [$selectExtra, $join, $joinParams] = $this->buildTranslationJoin($languageId);

        $sql = "
            SELECT c.*, {$selectExtra}
            FROM   `maa_currency_currencies` AS c
            {$join}
            WHERE  c.`is_active` = 1
            ORDER BY c.`display_order` ASC, c.`id` ASC
        ";

        $stmt = $this->prepareOrFail($sql);
        $pos  = 1;
        foreach ($joinParams as $v) {
            $stmt->bindValue($pos++, $v, PDO::PARAM_INT);
        }
        $stmt->execute();

        /** @var list<CurrencyDTO> $result */
        $result = array_map(
            static fn (array $row): CurrencyDTO => CurrencyDTO::fromRow($row),
            $this->fetchAllAssoc($stmt),
        );

        return $result;
    }

    // ================================================================== //
    //  Single-record lookups
    // ================================================================== //

    /** {@inheritDoc} */
    public function findById(int $id, ?int $languageId = null): ?CurrencyDTO
    {
        [$selectExtra, $join, $joinParams] = $this->buildTranslationJoin($languageId);

        $sql = "
            SELECT c.*, {$selectExtra}
            FROM   `maa_currency_currencies` AS c
            {$join}
            WHERE  c.`id` = ?
            LIMIT  1
        ";

        $stmt = $this->prepareOrFail($sql);
        $pos  = 1;
        foreach ($joinParams as $v) {
            $stmt->bindValue($pos++, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue($pos, $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $this->fetchAssoc($stmt);

        return $row !== null ? CurrencyDTO::fromRow($row) : null;
    }

    /** {@inheritDoc} */
    public function findByCode(string $code, ?int $languageId = null): ?CurrencyDTO
    {
        [$selectExtra, $join, $joinParams] = $this->buildTranslationJoin($languageId);

        $sql = "
            SELECT c.*, {$selectExtra}
            FROM   `maa_currency_currencies` AS c
            {$join}
            WHERE  c.`code` = ?
            LIMIT  1
        ";

        $stmt = $this->prepareOrFail($sql);
        $pos  = 1;
        foreach ($joinParams as $v) {
            $stmt->bindValue($pos++, $v, PDO::PARAM_INT);
        }
        $stmt->bindValue($pos, strtoupper($code));
        $stmt->execute();

        $row = $this->fetchAssoc($stmt);

        return $row !== null ? CurrencyDTO::fromRow($row) : null;
    }

    // ================================================================== //
    //  Translation management — single lookup
    // ================================================================== //

    /**
     * {@inheritDoc}
     *
     * Two reads: the currency's translation row (from `maa_currency_currency_translations`) and the language (from the LanguageCore
     * package, `LanguageSearchReaderInterface::getById`). Returns `null` when there is no translation row, and also
     * when the language is not in the package registry; a language that exists is enough, active or not.
     */
    public function findTranslation(int $currencyId, int $languageId): ?CurrencyTranslationDTO
    {
        $stmt = $this->prepareOrFail(
            'SELECT ct.id, ct.language_id, ct.name, ct.created_at, ct.updated_at
             FROM `maa_currency_currency_translations` ct
             WHERE ct.`currency_id` = ? AND ct.`language_id` = ?
             LIMIT 1',
        );
        $stmt->execute([$currencyId, $languageId]);

        $row = $this->fetchAssoc($stmt);
        if ($row === null) {
            return null;
        }

        // The language comes from the package; a translation row of a language that is not in the registry is not
        // returned (the same rule the former join on the language table applied).
        $language = $this->languageSearch->getById($languageId);

        return $language === null ? null : CurrencyTranslationDTO::fromRow([
            ...$row,
            'language_code' => $language->code,
            'language_name' => $language->name,
        ]);
    }

    /**
     * {@inheritDoc}
     *
     * @param  array<string, int|string> $columnFilters
     * @return array{
     *     data:       list<CurrencyTranslationDTO>,
     *     pagination: array{
     *         page:     int,
     *         per_page: int,
     *         total:    int,
     *         filtered: int
     *     }
     * }
     */
    public function listTranslationsForCurrencyPaginated(
        int     $currencyId,
        int     $page,
        int     $perPage,
        ?string $globalSearch,
        array   $columnFilters,
    ): array {
        $page   = max(1, $page);
        $limit  = max(1, min(200, $perPage));
        $offset = ($page - 1) * $limit;

        $globalTerm = $globalSearch !== null && trim($globalSearch) !== '' ? trim($globalSearch) : null;

        // ── This currency's translation rows by language id, with the SQL-side match flags of the text searches ──
        $select = 'ct.`id`, ct.`language_id`, ct.`name`, ct.`created_at`, ct.`updated_at`';
        $params = [':currency_id' => $currencyId];

        if ($globalTerm !== null) {
            $select .= ', (ct.`name` LIKE :global_text) AS m_global';
            $params[':global_text'] = '%' . $this->escapeLike($globalTerm) . '%';
        }

        if (isset($columnFilters['name'])) {
            $select .= ', (ct.`name` LIKE :trans_name) AS m_name';
            $params[':trans_name'] = '%' . $this->escapeLike((string) $columnFilters['name']) . '%';
        }

        $stmt = $this->prepareOrFail('SELECT ' . $select . ' FROM `maa_currency_currency_translations` ct WHERE ct.`currency_id` = :currency_id');
        $stmt->execute($params);

        /** @var array<int, array<string, mixed>> $translations */
        $translations = [];
        foreach ($this->fetchAllAssoc($stmt) as $row) {
            $languageId = $row['language_id'] ?? null;
            if (is_int($languageId) || is_string($languageId)) {
                $translations[(int) $languageId] = $row;
            }
        }

        // ── The languages come from the package (active ones only); merged by language id ──
        $kept     = [];
        $criteria = $this->languageCriteria($columnFilters, null);
        if ($criteria !== null) {
            $textMatches = [];
            if ($globalTerm !== null) {
                foreach ($this->languageSearch->search($this->languageCriteria($columnFilters, $globalTerm) ?? $criteria) as $language) {
                    $textMatches[$language->id] = true;
                }
            }

            foreach ($this->languageSearch->search($criteria) as $language) {
                $translation = $translations[$language->id] ?? null;

                if ($globalTerm !== null && !isset($textMatches[$language->id]) && !($translation !== null && $this->matched($translation, 'm_global'))) {
                    continue;
                }

                if (isset($columnFilters['name']) && !($translation !== null && $this->matched($translation, 'm_name'))) {
                    continue;
                }

                // has_translation: '1' = row exists, '0' = no row yet
                // Checks ct.id IS NOT NULL — consistent with CurrencyTranslationDTO::hasTranslation()
                if (isset($columnFilters['has_translation'])) {
                    $val = (string) $columnFilters['has_translation'];
                    if (($val === '1' && $translation === null) || ($val === '0' && $translation !== null)) {
                        continue;
                    }
                }

                $kept[] = [$language, $translation];
            }
        }

        $data = [];
        foreach (array_slice($kept, $offset, $limit) as [$language, $translation]) {
            $data[] = CurrencyTranslationDTO::fromRow([
                'id'            => $translation['id'] ?? null,
                'language_id'   => $language->id,
                'language_code' => $language->code,
                'language_name' => $language->name,
                'name'          => $translation['name'] ?? null,
                'created_at'    => $translation['created_at'] ?? null,
                'updated_at'    => $translation['updated_at'] ?? null,
            ]);
        }

        return [
            'data'       => $data,
            'pagination' => [
                'page'     => $page,
                'per_page' => $limit,
                'total'    => $this->languageSearch->count(new LanguageSearchCriteria(isActive: true)),
                'filtered' => count($kept),
            ],
        ];
    }

    /**
     * The package filter for the language side of the request, or `null` when it can match no language (an id below
     * 1). An empty code or name term filtered nothing before (`LIKE '%%'`), so it filters nothing now.
     *
     * @param array<string, int|string> $columnFilters
     */
    private function languageCriteria(array $columnFilters, ?string $text): ?LanguageSearchCriteria
    {
        $ids = [];
        if (isset($columnFilters['language_id'])) {
            $id = (int) $columnFilters['language_id'];
            if ($id < 1) {
                return null;
            }
            $ids = [$id];
        }

        $code = isset($columnFilters['language_code']) ? (string) $columnFilters['language_code'] : '';
        $name = isset($columnFilters['language_name']) ? (string) $columnFilters['language_name'] : '';

        return new LanguageSearchCriteria(
            ids: $ids,
            codeContains: $code !== '' ? $code : null,
            nameContains: $name !== '' ? $name : null,
            text: $text,
            isActive: true,
        );
    }

    // ================================================================== //
    //  Aggregates
    // ================================================================== //

    /** {@inheritDoc} */
    public function maxDisplayOrder(): int
    {
        return $this->scalarInt(
            'SELECT COALESCE(MAX(`display_order`), 0) FROM `maa_currency_currencies`',
        );
    }

    // ================================================================== //
    //  Private — currency list JOIN builder
    // ================================================================== //

    /**
     * Builds the SELECT fragment + LEFT JOIN for the currency display name.
     *
     * @return array{0: string, 1: string, 2: list<int>}
     *   [selectExtra, joinClause, bindParams]
     */
    private function buildTranslationJoin(?int $languageId): array
    {
        if ($languageId === null) {
            return [
                'NULL AS `translated_name`, NULL AS `translation_language_id`',
                '',
                [],
            ];
        }

        return [
            'COALESCE(ct.`name`, c.`name`) AS `translated_name`, ? AS `translation_language_id`',
            'LEFT JOIN `maa_currency_currency_translations` ct
                    ON ct.`currency_id` = c.`id` AND ct.`language_id` = ?',
            [$languageId, $languageId],
        ];
    }

    // ================================================================== //
    //  Private — shared utilities
    // ================================================================== //

    /**
     * @param array<string, mixed> $translation
     */
    private function matched(array $translation, string $flag): bool
    {
        return in_array($translation[$flag] ?? 0, [1, '1', true], true);
    }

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
     * @param list<int|string> $params
     */
    private function scalarInt(string $sql, array $params = []): int
    {
        $stmt = $this->prepareOrFail($sql);
        $stmt->execute($params);
        $val = $stmt->fetchColumn();

        return is_numeric($val) ? (int) $val : 0;
    }
}
