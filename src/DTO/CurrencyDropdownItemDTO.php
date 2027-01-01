<?php

declare(strict_types=1);

namespace Maatify\Currency\DTO;

use JsonSerializable;

final readonly class CurrencyDropdownItemDTO implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        public string $symbol,
        public int $isActive,
        public ?int $decimalPlaces = null,
    ) {}

    /**
     * @return array{id: int, name: string, code: string, symbol: string, is_active: int, decimal_places: int|null}
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'symbol' => $this->symbol,
            'is_active' => $this->isActive,
            'decimal_places' => $this->decimalPlaces,
        ];
    }
}
