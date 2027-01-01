<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\DTO;

use Maatify\Currency\DTO\CurrencyLanguageDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyLanguageDTO::class)]
final class CurrencyLanguageDTOTest extends TestCase
{
    #[Test]
    public function jsonSerialize_returns_the_documented_shape(): void
    {
        $dto = new CurrencyLanguageDTO(1, 'en', 'English');

        self::assertSame(
            ['id' => 1, 'code' => 'en', 'name' => 'English'],
            $dto->jsonSerialize(),
        );
    }
}
