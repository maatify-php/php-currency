<?php

declare(strict_types=1);

namespace Maatify\Currency\Contract;

/**
 * Tells the module whether a currency already appears in financial records.
 *
 * Implemented by the host application (which owns the financial tables), not
 * by this module. When no implementation is bound the write side fails
 * closed: every restricted change is treated as touching a used currency.
 */
interface CurrencyFinancialUsageCheckerInterface
{
    public function isUsedFinancially(int $currencyId, string $currencyCode): bool;
}
