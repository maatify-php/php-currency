<?php

declare(strict_types=1);

namespace Maatify\Currency\Command;

use Maatify\Currency\Exception\CurrencyInvalidArgumentException;

/**
 * Sets the active / inactive flag for a currency.
 *
 * The constructor validates that `id` is a positive integer. The service
 * verifies the target exists and uses the same locked write scope as structural
 * updates when the repository supports it.
 */
final readonly class UpdateCurrencyStatusCommand
{
    /**
     * @throws CurrencyInvalidArgumentException when id is not positive
     */
    public function __construct(
        public int  $id,
        public bool $isActive,
    ) {
        if ($id < 1) {
            throw CurrencyInvalidArgumentException::invalidIdentifier('id', $id);
        }
    }
}
