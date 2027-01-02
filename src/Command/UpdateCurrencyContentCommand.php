<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Replaces the name of an existing currency content row.
 *
 * The constructor validates that `contentId` is a positive integer and `name`
 * is not blank. The owning currency and language identity are immutable and
 * are not part of this command; schema length constraints remain enforced at
 * the database boundary.
 */
final readonly class UpdateCurrencyContentCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when contentId or name is invalid
     */
    public function __construct(
        public int    $contentId,
        public string $name,
    ) {
        if ($contentId < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('contentId', $contentId);
        }
        if (trim($name) === '') {
            throw CurrencyInvalidArgumentException::emptyField('name');
        }
    }
}
