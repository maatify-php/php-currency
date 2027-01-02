<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository\Pdo;

use Maatify\Currency\DTO\CurrencyDropdownCollectionDTO;
use Maatify\Currency\DTO\CurrencyDropdownItemDTO;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\CurrencyDropdownQueryInterface;
use PDO;
use PDOStatement;

/**
 * PDO read adapter for currency dropdown queries.
 *
 * Each query joins the exact nullable content identity with a null-safe
 * language-code match and performs no implicit fallback. Results are ordered
 * by display_order ascending, then id ascending; list queries are unbounded.
 */
final class PdoCurrencyDropdownQuery implements CurrencyDropdownQueryInterface
{
    private const CURRENCY_TABLE = 'maa_currency_currencies';
    private const CONTENT_TABLE = 'maa_currency_currency_contents';

    /**
     * @param PDO $pdo qualified connection in exception mode on the package schema
     */
    public function __construct(
        private readonly PDO $pdo,
    ) {}

    /** {@inheritDoc} */
    public function findById(int $id, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        $stmt = $this->prepareDropdownQuery('WHERE c.`id` = :id LIMIT 1');
        $this->executeWithParams($stmt, $this->paramsFor($languageCode) + [':id' => $id]);

        $row = $this->fetchAssoc($stmt);

        return $row !== null ? $this->hydrateItem($row) : null;
    }

    /** {@inheritDoc} */
    public function findByCode(string $code, ?string $languageCode = null): ?CurrencyDropdownItemDTO
    {
        $stmt = $this->prepareDropdownQuery('WHERE c.`code` = :code LIMIT 1');
        $this->executeWithParams($stmt, $this->paramsFor($languageCode) + [':code' => strtoupper(trim($code))]);

        $row = $this->fetchAssoc($stmt);

        return $row !== null ? $this->hydrateItem($row) : null;
    }

    /** {@inheritDoc} */
    public function listAllForDropdown(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        $stmt = $this->prepareDropdownQuery('ORDER BY c.`display_order` ASC, c.`id` ASC');
        $this->executeWithParams($stmt, $this->paramsFor($languageCode));

        return $this->hydrateCollection($stmt);
    }

    /** {@inheritDoc} */
    public function listActiveForDropdown(?string $languageCode = null): CurrencyDropdownCollectionDTO
    {
        $stmt = $this->prepareDropdownQuery('WHERE c.`is_active` = 1 ORDER BY c.`display_order` ASC, c.`id` ASC');
        $this->executeWithParams($stmt, $this->paramsFor($languageCode));

        return $this->hydrateCollection($stmt);
    }

    private function prepareDropdownQuery(string $whereOrder): PDOStatement
    {
        return $this->prepareOrFail(
            'SELECT
                c.`id`,
                ct.`name` AS `name`,
                :content_language_select AS `content_language_code`,
                c.`code`,
                c.`symbol`,
                c.`decimal_places`,
                c.`is_active`
            FROM `' . self::CURRENCY_TABLE . '` c
            LEFT JOIN `' . self::CONTENT_TABLE . '` ct
                ON ct.`currency_id` = c.`id` AND ct.`language_code` <=> :content_language_join
            ' . $whereOrder,
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function paramsFor(?string $languageCode): array
    {
        return [
            ':content_language_select' => $languageCode,
            ':content_language_join'   => $languageCode,
        ];
    }

    private function hydrateCollection(PDOStatement $stmt): CurrencyDropdownCollectionDTO
    {
        $items = [];
        foreach ($this->fetchAllAssoc($stmt) as $row) {
            $item = $this->hydrateItem($row);
            if ($item !== null) {
                $items[] = $item;
            }
        }

        return new CurrencyDropdownCollectionDTO($items);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateItem(array $row): ?CurrencyDropdownItemDTO
    {
        $id = $row['id'] ?? null;
        $name = $row['name'] ?? null;
        $code = $row['code'] ?? null;
        $symbol = $row['symbol'] ?? null;
        $isActive = $row['is_active'] ?? null;
        $decimalPlaces = $row['decimal_places'] ?? null;
        $languageCode = $row['content_language_code'] ?? null;

        if (!is_int($id) && !is_string($id)) {
            return null;
        }

        if ($name !== null && !is_string($name)) {
            return null;
        }

        if (!is_string($code) || trim($code) === '') {
            return null;
        }

        if (!is_string($symbol) || trim($symbol) === '') {
            return null;
        }

        if (!is_int($isActive) && !is_string($isActive)) {
            return null;
        }

        if ($languageCode !== null && !is_string($languageCode)) {
            return null;
        }

        return new CurrencyDropdownItemDTO(
            id: (int) $id,
            name: $name === null ? null : trim($name),
            code: trim($code),
            symbol: trim($symbol),
            isActive: (int) $isActive,
            decimalPlaces: is_int($decimalPlaces) || is_string($decimalPlaces) ? (int) $decimalPlaces : null,
            languageCode: $languageCode,
        );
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
}
