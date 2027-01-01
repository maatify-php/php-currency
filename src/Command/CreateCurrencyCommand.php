<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Carries all data required to persist a new structural currency row.
 *
 * The localized/unlocalized name lives in `maa_currency_currency_contents`
 * and is created separately through `CreateCurrencyContentCommand`.
 */
final class CreateCurrencyCommand
{
    public function __construct(
        public readonly string $code,
        public readonly string $symbol,
        public readonly int    $decimalPlaces,
        public readonly bool   $isActive     = true,
    ) {}
}
