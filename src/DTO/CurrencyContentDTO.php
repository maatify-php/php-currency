<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Immutable read-model for a stored currency content row.
 *
 * `language_code` is null for the unlocalized content identity and a string
 * for an exact language identity. The Host owns semantic language validation
 * and fallback policy; the Package stores and returns the exact row only.
 */
final readonly class CurrencyContentDTO implements JsonSerializable
{
    /**
     * @param string|null $languageCode null for the unlocalized content identity, otherwise the exact language code
     */
    public function __construct(
        public int     $id,
        public int     $currencyId,
        public ?string $languageCode,
        public string  $name,
        public string  $createdAt,
        public ?string $updatedAt,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: self::int($row['id']),
            currencyId: self::int($row['currency_id']),
            languageCode: self::nullableString($row['language_code'] ?? null),
            name: self::string($row['name']),
            createdAt: self::string($row['created_at']),
            updatedAt: self::nullableString($row['updated_at'] ?? null),
        );
    }

    /**
     * @return array{
     *     id:            int,
     *     currency_id:   int,
     *     language_code: string|null,
     *     name:          string,
     *     created_at:    string,
     *     updated_at:    string|null
     * }
     */
    public function jsonSerialize(): array
    {
        return [
            'id'            => $this->id,
            'currency_id'   => $this->currencyId,
            'language_code' => $this->languageCode,
            'name'          => $this->name,
            'created_at'    => $this->createdAt,
            'updated_at'    => $this->updatedAt,
        ];
    }

    private static function int(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }
        throw CurrencyInvalidArgumentException::unexpectedType('int field', $value);
    }

    private static function string(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        throw CurrencyInvalidArgumentException::unexpectedType('string field', $value);
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return self::string($value);
    }
}
