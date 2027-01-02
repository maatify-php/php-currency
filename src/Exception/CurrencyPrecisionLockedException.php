<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Thrown when a currency that is already used in financial records is asked to
 * change its code or move decimal_places from one value to another.
 *
 * Family  : Validation
 * HTTP    : 400
 * Category: VALIDATION
 */
final class CurrencyPrecisionLockedException extends InvalidArgumentMaatifyException implements CurrencyExceptionInterface
{
    /** Creates the validation failure for a code change on a financially used currency. */
    public static function codeChange(string $code): self
    {
        return new self(
            sprintf('Currency "%s" is used in financial records; its code cannot be changed.', $code),
        );
    }

    /** Creates the validation failure for a configured precision change on a used currency. */
    public static function decimalPlacesChange(string $code, int $from, int $to): self
    {
        return new self(
            sprintf(
                'Currency "%s" is used in financial records; decimal_places cannot be changed from %d to %d.',
                $code,
                $from,
                $to,
            ),
        );
    }
}
