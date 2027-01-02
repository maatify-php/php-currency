<?php

declare(strict_types=1);

namespace Maatify\Currency\Exception;

use Maatify\Exceptions\Exception\Conflict\GenericConflictMaatifyException;

/**
 * Thrown when a content row already exists for the exact
 * (`currency_id`, `language_code`) identity.
 *
 * Family  : Conflict
 * HTTP    : 409
 * Category: CONFLICT
 */
final class CurrencyContentAlreadyExistsException extends GenericConflictMaatifyException implements CurrencyExceptionInterface
{
    /** Creates the conflict for an existing exact content identity; null is unlocalized. */
    public static function for(int $currencyId, ?string $languageCode): self
    {
        return new self(sprintf(
            'Currency content already exists for currency id %d and language %s.',
            $currencyId,
            $languageCode === null ? 'NULL (unlocalized)' : '"' . $languageCode . '"',
        ));
    }
}
