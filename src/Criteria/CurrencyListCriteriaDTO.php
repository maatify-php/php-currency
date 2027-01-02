<?php

declare(strict_types=1);

namespace Maatify\Currency\Criteria;

use JsonSerializable;

/**
 * Typed management criteria for paginated currency reads.
 *
 * Every field is optional; omitted fields add no predicate.
 *
 * - `languageCode`: exact content identity to join; null requests the
 *   unlocalized identity (`language_code IS NULL`), a string requests that
 *   exact language; no implicit fallback applies.
 * - `search`: matches the currency code or exact-language content name.
 * - `code`: exact currency code (normalized to uppercase before matching).
 * - `name`: contains match on the exact-language content name.
 * - `isActive`: exact activation flag.
 * - `id`: exact currency identifier.
 */
final readonly class CurrencyListCriteriaDTO implements JsonSerializable
{
    public function __construct(
        public ?string $languageCode = null,
        public ?string $search = null,
        public ?string $code = null,
        public ?string $name = null,
        public ?bool $isActive = null,
        public ?int $id = null,
    ) {}

    /**
     * @return array{
     *     language_code: string|null,
     *     search: string|null,
     *     code: string|null,
     *     name: string|null,
     *     is_active: bool|null,
     *     id: int|null
     * }
     */
    public function jsonSerialize(): array
    {
        return [
            'language_code' => $this->languageCode,
            'search' => $this->search,
            'code' => $this->code,
            'name' => $this->name,
            'is_active' => $this->isActive,
            'id' => $this->id,
        ];
    }
}
