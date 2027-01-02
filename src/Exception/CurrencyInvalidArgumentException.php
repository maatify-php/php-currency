<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Thrown when an argument supplied to a currency operation is semantically invalid.
 *
 * Examples:
 *   - display_order < 1 in reorder()
 *   - decimal_places outside the supported 0..4 range
 *   - an unexpected value type in a DTO row-casting helper
 *
 * Family  : Validation
 * HTTP    : 400
 * Category: VALIDATION
 */
final class CurrencyInvalidArgumentException extends InvalidArgumentMaatifyException implements CurrencyExceptionInterface
{
    /** Creates the validation failure for a non-positive reorder target. */
    public static function invalidDisplayOrder(int $given): self
    {
        return new self(
            sprintf('display_order must be >= 1, got %d.', $given),
        );
    }

    /** Creates the validation failure for a decimal_places value outside 0..4. */
    public static function invalidDecimalPlaces(int $given): self
    {
        return new self(
            sprintf('decimal_places must be an integer between 0 and 4, got %d.', $given),
        );
    }

    /** Creates the validation failure for an unexpected value type in a DTO row field. */
    public static function unexpectedType(string $field, mixed $value): self
    {
        return new self(
            sprintf(
                'Field "%s" has unexpected type %s.',
                $field,
                get_debug_type($value),
            ),
        );
    }
}
