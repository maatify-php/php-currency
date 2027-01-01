<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Replaces the name of an existing currency content row.
 *
 * The owning currency and language identity are immutable and are not part of
 * this command.
 */
final class UpdateCurrencyContentCommand
{
    public function __construct(
        public readonly int    $contentId,
        public readonly string $name,
    ) {}
}
