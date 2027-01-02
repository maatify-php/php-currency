<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Exception\Validation\InvalidArgumentMaatifyException;

/**
 * Thrown when an argument supplied to a currency operation or command is
 * semantically invalid.
 *
 * Examples:
 *   - display_order < 1 in reorder()
 *   - decimal_places outside the supported 0..4 range
 *   - a blank required command field
 *   - a non-positive Host identifier
 *   - a currency code that is not three ASCII letters
 *   - an unexpected value type in a DTO row-casting helper
 *
 * Family  : Validation
 * HTTP    : 400
 * Category: VALIDATION
 */
final class CurrencyInvalidArgumentException extends InvalidArgumentMaatifyException implements CurrencyExceptionInterface
{
    /** Creates the validation failure for a required non-blank string field. */
    public static function emptyField(string $field): self
    {
        return new self(
            sprintf('Field "%s" must not be empty.', $field),
        );
    }

    /** Creates the validation failure for a non-positive Host integer identifier. */
    public static function invalidIdentifier(string $field, int $given): self
    {
        return new self(
            sprintf('Field "%s" must be a positive integer, got %d.', $field, $given),
        );
    }

    /** Creates the validation failure for a currency code outside the three-letter ISO 4217 shape. */
    public static function invalidCode(string $code): self
    {
        return new self(
            sprintf('Field "code" must be a three-letter ISO 4217 code, got "%s".', $code),
        );
    }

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
