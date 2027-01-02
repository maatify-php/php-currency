<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Immutable structural read-model for a single currency row, optionally
 * enriched with the exact-language content name requested by the query.
 *
 * `name` is the content row for the exact requested `language_code` (a null
 * language code requests the unlocalized `language_code IS NULL` content).
 * The Package performs no implicit language fallback; when no content row
 * exists for that exact identity, `name` is null and the Host decides any
 * fallback policy.
 */
final readonly class CurrencyDTO implements JsonSerializable
{
    /**
     * @param string|null $name exact-language content name for `$languageCode`; null when absent
     * @param string|null $languageCode exact content language requested; null requests unlocalized content
     * @param int|null $decimalPlaces configured ISO 4217 minor units 0..4, or null when unset
     */
    public function __construct(
        public int     $id,
        public string  $code,
        public string  $symbol,
        public bool    $isActive,
        public int     $displayOrder,
        public string  $createdAt,
        public ?string $updatedAt,
        public ?string $name = null,
        public ?string $languageCode = null,
        public ?int    $decimalPlaces = null,
    ) {}

    // ------------------------------------------------------------------ //
    //  Factory
    // ------------------------------------------------------------------ //

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: self::int($row['id']),
            code: self::string($row['code']),
            symbol: self::string($row['symbol']),
            isActive: self::bool($row['is_active']),
            displayOrder: self::int($row['display_order']),
            createdAt: self::string($row['created_at']),
            updatedAt: self::nullableString($row['updated_at'] ?? null),
            name: self::nullableString($row['name'] ?? null),
            languageCode: self::nullableString($row['content_language_code'] ?? null),
            decimalPlaces: self::nullableInt($row['decimal_places'] ?? null),
        );
    }

    // ------------------------------------------------------------------ //
    //  Convenience
    // ------------------------------------------------------------------ //

    /** Returns true when an exact-language content row supplied the name. */
    public function hasContent(): bool
    {
        return $this->name !== null;
    }

    // ------------------------------------------------------------------ //
    //  Serialisation — single source of truth for the JSON shape
    // ------------------------------------------------------------------ //

    /**
     * @return array{
     *     id:             int,
     *     code:           string,
     *     symbol:         string,
     *     decimal_places: int|null,
     *     is_active:      bool,
     *     display_order:  int,
     *     created_at:     string,
     *     updated_at:     string|null,
     *     name:           string|null,
     *     language_code:  string|null
     * }
     */
    public function jsonSerialize(): array
    {
        return [
            'id'             => $this->id,
            'code'           => $this->code,
            'symbol'         => $this->symbol,
            'decimal_places' => $this->decimalPlaces,
            'is_active'      => $this->isActive,
            'display_order'  => $this->displayOrder,
            'created_at'     => $this->createdAt,
            'updated_at'     => $this->updatedAt,
            'name'           => $this->name,
            'language_code'  => $this->languageCode,
        ];
    }

    // ------------------------------------------------------------------ //
    //  Private — type-safe row casting helpers
    // ------------------------------------------------------------------ //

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

    private static function bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_string($value)) {
            return (bool) $value;
        }
        throw CurrencyInvalidArgumentException::unexpectedType('bool field', $value);
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        return self::string($value);
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        return self::int($value);
    }
}
