<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;
use Maatify\Currency\Exception\CurrencyHydrationException;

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
     * @throws CurrencyHydrationException when a required field is missing, mistyped, or out of range
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: self::positiveId($row['id'] ?? null, 'id'),
            currencyId: self::positiveId($row['currency_id'] ?? null, 'currency_id'),
            languageCode: self::nullableNonBlankString($row['language_code'] ?? null, 'language_code'),
            name: self::nonBlankString($row['name'] ?? null, 'name'),
            createdAt: self::nonBlankString($row['created_at'] ?? null, 'created_at'),
            updatedAt: self::nullableNonBlankString($row['updated_at'] ?? null, 'updated_at'),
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

    private static function nullableNonBlankString(mixed $value, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        return self::nonBlankString($value, $field);
    }
}
