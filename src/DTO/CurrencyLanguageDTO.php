<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;

/**
 * Read-only snapshot of a Host-provided language identity used by currency
 * translations.
 *
 * The Package does not own language identity and does not depend on a language
 * package or table; the Host supplies these values through
 * `CurrencyLanguageDirectoryInterface`.
 */
final readonly class CurrencyLanguageDTO implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
    ) {}

    /**
     * @return array{id: int, code: string, name: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
        ];
    }
}
