<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Carries all data required to persist a new structural currency row.
 *
 * The constructor validates the input contract: `code` must be a three-letter
 * ASCII ISO 4217 code (the service normalizes it to uppercase), `symbol` must
 * not be blank, and `decimalPlaces` must be 0..4. `isActive` defaults to true.
 * Schema length and uniqueness constraints remain enforced at the database
 * boundary. Display order is assigned by the Package ordering integration,
 * never supplied here. The localized/unlocalized name lives in
 * `maa_currency_currency_contents` and is created separately through
 * `CreateCurrencyContentCommand`.
 */
final readonly class CreateCurrencyCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when code, symbol, or decimalPlaces is invalid
     */
    public function __construct(
        public string $code,
        public string $symbol,
        public int    $decimalPlaces,
        public bool   $isActive     = true,
    ) {
        if (preg_match('/\A[A-Za-z]{3}\z/', $code) !== 1) {
            throw CurrencyInvalidArgumentException::invalidCode($code);
        }
        if (trim($symbol) === '') {
            throw CurrencyInvalidArgumentException::emptyField('symbol');
        }
        if ($decimalPlaces < 0 || $decimalPlaces > 4) {
            throw CurrencyInvalidArgumentException::invalidDecimalPlaces($decimalPlaces);
        }
    }
}
