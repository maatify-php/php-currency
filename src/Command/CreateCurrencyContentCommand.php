<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

/**
 * Creates the unlocalized or exact-language content row of one currency.
 *
 * A `null` language code is the single unlocalized identity; a non-null value
 * is an exact language identity. The Host owns semantic language validation
 * and locale/fallback policy.
 */
final class CreateCurrencyContentCommand
{
    public function __construct(
        public readonly int     $currencyId,
        public readonly ?string $languageCode,
        public readonly string  $name,
    ) {}
}
