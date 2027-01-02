<?php

declare(strict_types=1);

namespace Maatify\Currency\Criteria;

use JsonSerializable;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Typed management criteria for paginated content reads of one currency.
 *
 * `languageCode` is an optional exact non-null language filter; `name` is a
 * contains filter on the content name; `search` matches the content name or
 * language code fragment. The Host owns semantic language support and
 * fallback policy.
 *
 * The constructor validates filter values: every non-null filter must not be
 * blank. Invalid filters fail before any persistence call.
 */
final readonly class CurrencyContentListCriteriaDTO implements JsonSerializable
{
    /**
     * @throws CurrencyInvalidArgumentException when any supplied filter is invalid
     */
    public function __construct(
        public ?string $languageCode = null,
        public ?string $name = null,
        public ?string $search = null,
    ) {
        if ($languageCode !== null && trim($languageCode) === '') {
            throw CurrencyInvalidArgumentException::emptyField('languageCode');
        }
        if ($name !== null && trim($name) === '') {
            throw CurrencyInvalidArgumentException::emptyField('name');
        }
        if ($search !== null && trim($search) === '') {
            throw CurrencyInvalidArgumentException::emptyField('search');
        }
    }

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
