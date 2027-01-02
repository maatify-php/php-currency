<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Command;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CreateCurrencyCommand::class)]
#[CoversClass(CreateCurrencyContentCommand::class)]
#[CoversClass(DeleteCurrencyContentCommand::class)]
#[CoversClass(UpdateCurrencyCommand::class)]
#[CoversClass(UpdateCurrencyContentCommand::class)]
#[CoversClass(UpdateCurrencyStatusCommand::class)]
#[CoversClass(CurrencyInvalidArgumentException::class)]
/**
 * Unit coverage for Command self-validation contracts and readonly value-object shape.
 */
final class CommandValidationTest extends TestCase
{
    /** @return iterable<string, array{class-string}> */
    public static function commandClasses(): iterable
    {
        yield 'create currency' => [CreateCurrencyCommand::class];
        yield 'update currency' => [UpdateCurrencyCommand::class];
        yield 'update currency status' => [UpdateCurrencyStatusCommand::class];
        yield 'create content' => [CreateCurrencyContentCommand::class];
        yield 'update content' => [UpdateCurrencyContentCommand::class];
        yield 'delete content' => [DeleteCurrencyContentCommand::class];
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('commandClasses')]
    public function commands_are_final_readonly_value_objects(string $class): void
    {
        $reflection = new ReflectionClass($class);

        self::assertTrue($reflection->isFinal(), $class);
        self::assertTrue($reflection->isReadOnly(), $class);
    }

    #[Test]
    public function createCurrency_validatesAndCarriesInput(): void
    {
        $command = new CreateCurrencyCommand('usd', '$', 2);
        self::assertSame('usd', $command->code);
        self::assertSame('$', $command->symbol);
        self::assertSame(2, $command->decimalPlaces);
        self::assertTrue($command->isActive);

        $boundary = new CreateCurrencyCommand('JPY', '¥', 4, false);
        self::assertSame(4, $boundary->decimalPlaces);
        self::assertFalse($boundary->isActive);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'too short' => ['US'];
        yield 'too long' => ['USDD'];
        yield 'digit' => ['US1'];
        yield 'symbol' => ['U$D'];
        yield 'embedded whitespace' => ['US D'];
    }

    #[Test]
    #[DataProvider('invalidCodes')]
    public function createCurrency_rejectsInvalidCode(string $code): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('three-letter ISO 4217 code');

        new CreateCurrencyCommand($code, '$', 2);
    }

    #[Test]
    public function createCurrency_rejectsBlankSymbol(): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('Field "symbol" must not be empty.');

        new CreateCurrencyCommand('USD', " \t", 2);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidPrecisions(): iterable
    {
        yield 'negative' => [-1];
        yield 'five' => [5];
        yield 'large' => [100];
    }

    #[Test]
    #[DataProvider('invalidPrecisions')]
    public function createCurrency_rejectsPrecisionOutsideZeroToFour(int $precision): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('decimal_places must be an integer between 0 and 4');

        new CreateCurrencyCommand('USD', '$', $precision);
    }

    #[Test]
    public function updateCurrency_validatesAndAllowsNullPrecision(): void
    {
        $command = new UpdateCurrencyCommand(7, 'usd', '$', true, null);
        self::assertSame(7, $command->id);
        self::assertNull($command->decimalPlaces);

        $withPrecision = new UpdateCurrencyCommand(7, 'EUR', '€', false, 0);
        self::assertSame(0, $withPrecision->decimalPlaces);
        self::assertFalse($withPrecision->isActive);
    }

    /** @return iterable<string, array{int}> */
    public static function invalidIds(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
    }

    #[Test]
    #[DataProvider('invalidIds')]
    public function updateCurrency_rejectsNonPositiveId(int $id): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('Field "id" must be a positive integer');

        new UpdateCurrencyCommand($id, 'USD', '$', true, 2);
    }

    #[Test]
    #[DataProvider('invalidCodes')]
    public function updateCurrency_rejectsInvalidCode(string $code): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('three-letter ISO 4217 code');

        new UpdateCurrencyCommand(1, $code, '$', true, 2);
    }

    #[Test]
    public function updateCurrency_rejectsBlankSymbolAndInvalidPrecision(): void
    {
        try {
            new UpdateCurrencyCommand(1, 'USD', '   ', true, 2);
            self::fail('Blank symbol must be rejected.');
        } catch (CurrencyInvalidArgumentException $e) {
            self::assertStringContainsString('symbol', $e->getMessage());
        }

        $this->expectException(CurrencyInvalidArgumentException::class);
        new UpdateCurrencyCommand(1, 'USD', '$', true, 5);
    }

    #[Test]
    #[DataProvider('invalidIds')]
    public function updateCurrencyStatus_rejectsNonPositiveId(int $id): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('Field "id" must be a positive integer');

        new UpdateCurrencyStatusCommand($id, false);
    }

    #[Test]
    public function updateCurrencyStatus_acceptsPositiveId(): void
    {
        $command = new UpdateCurrencyStatusCommand(1, false);
        self::assertSame(1, $command->id);
        self::assertFalse($command->isActive);
    }

    #[Test]
    public function createCurrencyContent_validatesContractAndAllowsNullOrTrailingSpaceLanguage(): void
    {
        $unlocalized = new CreateCurrencyContentCommand(1, null, 'US Dollar');
        self::assertNull($unlocalized->languageCode);

        $localized = new CreateCurrencyContentCommand(1, 'ar ', 'دولار أمريكي');
        self::assertSame('ar ', $localized->languageCode);
    }

    #[Test]
    #[DataProvider('invalidIds')]
    public function createCurrencyContent_rejectsNonPositiveCurrencyId(int $id): void
    {
        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('Field "currencyId" must be a positive integer');

        new CreateCurrencyContentCommand($id, null, 'US Dollar');
    }

    #[Test]
    public function createCurrencyContent_rejectsBlankLanguageCodeAndName(): void
    {
        try {
            new CreateCurrencyContentCommand(1, " \t", 'US Dollar');
            self::fail('Blank language code must be rejected.');
        } catch (CurrencyInvalidArgumentException $e) {
            self::assertStringContainsString('languageCode', $e->getMessage());
        }

        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('Field "name" must not be empty.');

        new CreateCurrencyContentCommand(1, null, '   ');
    }

    #[Test]
    public function updateCurrencyContent_validatesContract(): void
    {
        $command = new UpdateCurrencyContentCommand(5, 'New name');
        self::assertSame(5, $command->contentId);

        try {
            new UpdateCurrencyContentCommand(0, 'New name');
            self::fail('Zero contentId must be rejected.');
        } catch (CurrencyInvalidArgumentException $e) {
            self::assertStringContainsString('contentId', $e->getMessage());
        }

        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('name');
        new UpdateCurrencyContentCommand(5, ' ');
    }

    #[Test]
    public function deleteCurrencyContent_validatesContract(): void
    {
        $command = new DeleteCurrencyContentCommand(5);
        self::assertSame(5, $command->contentId);

        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->expectExceptionMessage('contentId');
        new DeleteCurrencyContentCommand(-1);
    }

    #[Test]
    public function createCurrencyWithoutPrecisionIsATypeError(): void
    {
        $this->expectException(\ArgumentCountError::class);
        (new ReflectionClass(CreateCurrencyCommand::class))->newInstanceArgs(['XYZ', 'x']);
    }
}
