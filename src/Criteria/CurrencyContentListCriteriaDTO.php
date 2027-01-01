<?php

declare(strict_types=1);

namespace Maatify\Currency\Criteria;

use JsonSerializable;

/**
 * Typed management criteria for paginated content reads of one currency.
 *
 * `languageCode` is an optional exact non-null language filter; `name` is a
 * contains filter on the content name; `search` matches the content name or
 * language code fragment. The Host owns semantic language support and
 * fallback policy.
 */
final readonly class CurrencyContentListCriteriaDTO implements JsonSerializable
{
    public function __construct(
        public ?string $languageCode = null,
        public ?string $name = null,
        public ?string $search = null,
    ) {}

    /**
     * @return array{
     *     language_code: string|null,
     *     name: string|null,
     *     search: string|null
     * }
     */
    public function jsonSerialize(): array
    {
        return [
            'language_code' => $this->languageCode,
            'name' => $this->name,
            'search' => $this->search,
        ];
    }
}
