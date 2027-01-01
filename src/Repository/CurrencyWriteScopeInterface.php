<?php

declare(strict_types=1);

namespace Maatify\Currency\Repository;

use Closure;
use Maatify\Currency\DTO\CurrencyDTO;

/** Serializes currency validation and its write on the same connection. */
interface CurrencyWriteScopeInterface
{
    /** @param Closure(CurrencyDTO): CurrencyDTO $write */
    public function withLockedCurrency(int $id, Closure $write): CurrencyDTO;
}
