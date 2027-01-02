<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Carries all data required to update an existing structural currency row
 * (full replace).
 *
 * The constructor validates the input contract: `id` must be a positive
 * integer, `code` must be a three-letter ASCII ISO 4217 code (the service
 * normalizes it to uppercase), `symbol` must not be blank, and a non-null
 * `decimalPlaces` must be 0..4; a null `decimalPlaces` leaves the stored value
 * untouched. Names live in `maa_currency_currency_contents` and are updated
 * through the content commands; display order changes use the dedicated
 * reorder operation.
 */
final readonly class UpdateCurrencyCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when id, code, symbol, or decimalPlaces is invalid
     */
    public function __construct(
        public int    $id,
        public string $code,
        public string $symbol,
        public bool   $isActive,
        public ?int   $decimalPlaces = null,
    ) {
        if ($id < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('id', $id);
        }
        if (preg_match('/\A[A-Za-z]{3}\z/', $code) !== 1) {
            throw CurrencyInvalidArgumentException::invalidCode($code);
        }
        if (trim($symbol) === '') {
            throw CurrencyInvalidArgumentException::emptyField('symbol');
        }
        if ($decimalPlaces !== null && ($decimalPlaces < 0 || $decimalPlaces > 4)) {
            throw CurrencyInvalidArgumentException::invalidDecimalPlaces($decimalPlaces);
        }
    }
}
