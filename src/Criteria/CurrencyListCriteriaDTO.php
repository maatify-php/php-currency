<?php

declare(strict_types=1);

namespace Maatify\Currency\Criteria;

use JsonSerializable;

/**
 * Typed management criteria for paginated currency reads.
 *
 * `languageCode` selects the exact content identity to join: null requests
 * the unlocalized content identity (`language_code IS NULL`); a non-null
 * value requests that exact language. No implicit language fallback applies.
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
