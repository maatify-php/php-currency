<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;

/**
 * Immutable dropdown read-model for one currency.
 *
 * `name` is the exact-language content name requested by the query (null
 * `languageCode` selects the unlocalized content identity). No implicit
 * fallback is applied; `name` is null when no content row exists for that
 * exact identity.
 */
final readonly class CurrencyDropdownItemDTO implements JsonSerializable
{
    /**
     * @param string|null $name exact-language content name; null when absent for the requested identity
     * @param int $isActive stored activation flag (1 active, 0 hidden)
     * @param int|null $decimalPlaces configured ISO 4217 minor units 0..4, or null when unset
     * @param string|null $languageCode exact content language requested; null requests unlocalized content
     */
    public function __construct(
        public int $id,
        public ?string $name,
        public string $code,
        public string $symbol,
        public int $isActive,
        public ?int $decimalPlaces = null,
        public ?string $languageCode = null,
    ) {}

    /** Returns true when the exact content row supplied a name. */
    public function hasContent(): bool
    {
        return $this->name !== null;
    }

    /**
     * @return array{
     *     id: int,
     *     name: string|null,
     *     code: string,
     *     symbol: string,
     *     is_active: int,
     *     decimal_places: int|null,
     *     language_code: string|null
     * }
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'symbol' => $this->symbol,
            'is_active' => $this->isActive,
            'decimal_places' => $this->decimalPlaces,
            'language_code' => $this->languageCode,
        ];
    }
}
