<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Enum\ErrorCodeEnum;
use Maatify\Exceptions\Exception\System\SystemMaatifyException;

/**
 * Thrown when a stored database row cannot be hydrated into a package DTO
 * because a required field is missing, has the wrong type, or falls outside
 * the documented stored value range.
 *
 * Malformed persisted data is a system-level data-integrity failure, not a
 * caller validation error; repositories never silently drop malformed rows or
 * coerce out-of-range values.
 *
 * Family  : System
 * HTTP    : 500
 * Category: SYSTEM
 * Code    : MAATIFY_ERROR
 */
final class CurrencyHydrationException extends SystemMaatifyException implements CurrencyExceptionInterface
{
    /** Uses the generic system error code for malformed persisted data. */
    protected function defaultErrorCode(): ErrorCodeEnum
    {
        return ErrorCodeEnum::MAATIFY_ERROR;
    }

    /** Creates the hydration failure for a missing or malformed stored field. */
    public static function invalidField(string $field): self
    {
        return new self(sprintf('Stored field "%s" is missing or malformed.', $field));
    }
}
