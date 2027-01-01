<?php

declare(strict_types=1);

namespace Maatify\Currency\Contract;

use Maatify\Currency\DTO\CurrencyLanguageDTO;

/**
 * Host-provided read boundary for the language identities used by currency
 * translations.
 *
 * Language identity and activation are owned by the Host. The Package never
 * reads, joins, creates, or references a Host language table and does not
 * depend on any specific language package. Bind an implementation backed by
 * the Host's own language store (or an adapter over it).
 */
interface CurrencyLanguageDirectoryInterface
{
    /**
     * Returns every active language ordered by ascending language id.
     *
     * @return list<CurrencyLanguageDTO>
     */
    public function listActiveLanguages(): array;

    /**
     * Returns one language by its Host-provided id (active or inactive), or
     * null when the Host does not know that id.
     */
    public function findLanguageById(int $languageId): ?CurrencyLanguageDTO;
}
