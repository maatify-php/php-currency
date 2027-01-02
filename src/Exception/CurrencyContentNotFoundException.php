<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Exception\NotFound\ResourceNotFoundMaatifyException;

/**
 * Thrown when no currency content row exists for the requested id.
 *
 * Family  : NotFound
 * HTTP    : 404
 * Category: NOT_FOUND
 */
final class CurrencyContentNotFoundException extends ResourceNotFoundMaatifyException implements CurrencyExceptionInterface
{
    /** Creates the not-found failure for a missing content row id. */
    public static function withId(int $contentId): self
    {
        return new self(sprintf('No currency content found for id %d.', $contentId));
    }
}
