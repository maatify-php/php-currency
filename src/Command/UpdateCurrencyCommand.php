<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Carries all data required to update an existing structural currency row
 * (full replace). Names live in `maa_currency_currency_contents` and are
 * updated through the content commands.
 */
final class UpdateCurrencyCommand
{
    public function __construct(
        public readonly int    $id,
        public readonly string $code,
        public readonly string $symbol,
        public readonly bool   $isActive,
        public readonly ?int   $decimalPlaces = null,
    ) {}
}
