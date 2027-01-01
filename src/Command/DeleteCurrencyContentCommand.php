<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Deletes an existing currency content row by its content identity.
 */
final class DeleteCurrencyContentCommand
{
    public function __construct(
        public readonly int $contentId,
    ) {}
}
