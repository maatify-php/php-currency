<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;
use Maatify\Currency\Exception\CurrencyHydrationException;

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
     * @throws CurrencyHydrationException when a required field is missing, mistyped, or out of range
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: self::positiveId($row['id'] ?? null, 'id'),
            code: self::code($row['code'] ?? null),
            symbol: self::nonBlankString($row['symbol'] ?? null, 'symbol'),
            isActive: self::bool($row['is_active'] ?? null, 'is_active'),
            displayOrder: self::displayOrder($row['display_order'] ?? null),
            createdAt: self::nonBlankString($row['created_at'] ?? null, 'created_at'),
            updatedAt: self::nullableNonBlankString($row['updated_at'] ?? null, 'updated_at'),
            name: self::nullableNonBlankString($row['name'] ?? null, 'name'),
            languageCode: self::nullableString($row['content_language_code'] ?? null, 'content_language_code'),
            decimalPlaces: self::nullableDecimalPlaces($row['decimal_places'] ?? null),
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

    private static function int(mixed $value, string $field): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $value) === 1) {
            return (int) $value;
        }
        throw CurrencyHydrationException::invalidField($field);
    }

    private static function positiveId(mixed $value, string $field): int
    {
        $int = self::int($value, $field);
        if ($int < 1 || $int > 4294967295) {
            throw CurrencyHydrationException::invalidField($field);
        }
        return $int;
    }

    private static function displayOrder(mixed $value): int
    {
        $int = self::int($value, 'display_order');
        if ($int < 0 || $int > 4294967295) {
            throw CurrencyHydrationException::invalidField('display_order');
        }
        return $int;
    }

    private static function nullableDecimalPlaces(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $int = self::int($value, 'decimal_places');
        if ($int < 0 || $int > 4) {
            throw CurrencyHydrationException::invalidField('decimal_places');
        }
        return $int;
    }

    private static function string(mixed $value, string $field): string
    {
        if (is_string($value)) {
            return $value;
        }
        throw CurrencyHydrationException::invalidField($field);
    }

    private static function nonBlankString(mixed $value, string $field): string
    {
        $string = self::string($value, $field);
        if (trim($string) === '') {
            throw CurrencyHydrationException::invalidField($field);
        }
        return $string;
    }

    private static function code(mixed $value): string
    {
        $code = self::string($value, 'code');
        if (preg_match('/\A[A-Za-z]{3}\z/', $code) !== 1) {
            throw CurrencyHydrationException::invalidField('code');
        }
        return $code;
    }

    private static function bool(mixed $value, string $field): bool
    {
        if (in_array($value, [0, 1, '0', '1'], true)) {
            return $value === 1 || $value === '1';
        }
        throw CurrencyHydrationException::invalidField($field);
    }

    private static function nullableString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        return self::string($value, $field);
    }

    private static function nullableNonBlankString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        return self::nonBlankString($value, $field);
    }
}
