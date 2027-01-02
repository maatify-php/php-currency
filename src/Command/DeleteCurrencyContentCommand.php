<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Deletes an existing currency content row by its content identity.
 *
 * The constructor validates that `contentId` is a positive integer.
 */
final readonly class DeleteCurrencyContentCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when contentId is not positive
     */
    public function __construct(
        public int $contentId,
    ) {
        if ($contentId < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('contentId', $contentId);
        }
    }
}
