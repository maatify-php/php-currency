<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Sets the active / inactive flag for a currency.
 *
 * The service verifies the target exists and uses the same locked write scope
 * as structural updates when the repository supports it.
 */
final class UpdateCurrencyStatusCommand
{
    public function __construct(
        public readonly int  $id,
        public readonly bool $isActive,
    ) {}
}
