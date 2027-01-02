<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Carries all data required to persist a new structural currency row.
 *
 * `code` is normalized to uppercase by the service; `decimalPlaces` is
 * required and must be 0..4; `isActive` defaults to true. Display order is
 * assigned by the Package ordering integration, never supplied here. The
 * localized/unlocalized name lives in `maa_currency_currency_contents` and is
 * created separately through `CreateCurrencyContentCommand`.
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
