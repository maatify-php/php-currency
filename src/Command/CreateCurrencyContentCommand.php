<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Creates the unlocalized or exact-language content row of one currency.
 *
 * The constructor validates that `currencyId` is a positive integer, `name` is
 * not blank, and a non-null `languageCode` is not blank. A `null` language code
 * is the single unlocalized identity; a non-null value is an exact language
 * identity. Schema length, uniqueness, and referential constraints remain
 * enforced at the database boundary. The Host owns semantic language
 * validation and locale/fallback policy.
 */
final readonly class CreateCurrencyContentCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when currencyId, languageCode, or name is invalid
     */
    public function __construct(
        public int     $currencyId,
        public ?string $languageCode,
        public string  $name,
    ) {
        if ($currencyId < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('currencyId', $currencyId);
        }
        if ($languageCode !== null && trim($languageCode) === '') {
            throw CurrencyInvalidArgumentException::emptyField('languageCode');
        }
        if (trim($name) === '') {
            throw CurrencyInvalidArgumentException::emptyField('name');
        }
    }
}
