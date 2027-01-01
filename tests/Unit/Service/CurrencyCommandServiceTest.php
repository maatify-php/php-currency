<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Service;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\DeleteCurrencyTranslationCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Command\UpsertCurrencyTranslationCommand;
use Maatify\Currency\Repository\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyTranslationDTO;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Currency\Service\CurrencyCommandService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyCommandService::class)]
final class CurrencyCommandServiceTest extends TestCase
{
    // ------------------------------------------------------------------ //
    //  create — decimal_places validation
    // ------------------------------------------------------------------ //

    /** @return iterable<string, array{int}> */
    public static function validPrecisions(): iterable
    {
        foreach ([0, 2, 3, 4] as $p) {
            yield "decimal_places {$p}" => [$p];
        }
    }

    #[Test]
    #[DataProvider('validPrecisions')]
    public function create_acceptsPrecisionBetweenZeroAndFour(int $precision): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $service->create(new CreateCurrencyCommand('jpy', 'Yen', '¥', $precision));

        self::assertCount(1, $repo->created);
        self::assertSame('JPY', $repo->created[0]->code);
        self::assertSame($precision, $repo->created[0]->decimalPlaces);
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
    public function create_rejectsPrecisionOutsideZeroToFour(int $precision): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyInvalidArgumentException::class);
        try {
            $service->create(new CreateCurrencyCommand('XYZ', 'X', 'x', $precision));
        } finally {
            self::assertSame([], $repo->created);
        }
    }

    #[Test]
    public function create_withoutPrecisionIsATypeError(): void
    {
        $this->expectException(\ArgumentCountError::class);
        /** @phpstan-ignore-next-line deliberately missing the required argument */
        new CreateCurrencyCommand('XYZ', 'X', 'x');
    }

    // ------------------------------------------------------------------ //
    //  update — validation
    // ------------------------------------------------------------------ //

    #[Test]
    #[DataProvider('invalidPrecisions')]
    public function update_rejectsPrecisionOutsideZeroToFour(int $precision): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', null)]),
            new FakeUsageChecker(false),
        );

        $this->expectException(CurrencyInvalidArgumentException::class);
        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, $precision));
        } finally {
            self::assertSame([], $repo->updated);
        }
    }

    // ------------------------------------------------------------------ //
    //  update — protection after financial use
    // ------------------------------------------------------------------ //

    #[Test]
    public function update_allowsFirstTimeSetupOfAUsedCurrency(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', null)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 2));

        self::assertCount(1, $repo->updated);
        self::assertSame(2, $repo->updated[0]->decimalPlaces);
        self::assertSame(0, $checker->calls, 'NULL -> value never consults the usage checker');
    }

    #[Test]
    public function update_rejectsValueToOtherValueOnAUsedCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            new FakeUsageChecker(true),
        );

        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 3));
            self::fail('Expected CurrencyPrecisionLockedException.');
        } catch (CurrencyPrecisionLockedException) {
            self::assertSame([], $repo->updated, 'the row must not change');
        }
    }

    #[Test]
    public function update_allowsValueToOtherValueOnAnUnusedCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            new FakeUsageChecker(false),
        );

        $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 3));

        self::assertSame(3, $repo->updated[0]->decimalPlaces);
    }

    #[Test]
    public function update_rejectsCodeChangeOnAUsedCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            new FakeUsageChecker(true),
        );

        try {
            $service->update(new UpdateCurrencyCommand(1, 'USX', 'US Dollar', '$', true, 2));
            self::fail('Expected CurrencyPrecisionLockedException.');
        } catch (CurrencyPrecisionLockedException) {
            self::assertSame([], $repo->updated);
        }
    }

    #[Test]
    public function update_allowsCodeChangeOnAnUnusedCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            new FakeUsageChecker(false),
        );

        $service->update(new UpdateCurrencyCommand(1, 'usx', 'US Dollar', '$', true, 2));

        self::assertSame('USX', $repo->updated[0]->code);
    }

    #[Test]
    public function update_allowsNameAndSymbolChangesOnAUsedCurrency(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'usd', 'Dollar', 'US$', false, 2));

        self::assertCount(1, $repo->updated);
        self::assertSame(0, $checker->calls);
    }

    #[Test]
    public function update_withNullPrecisionLeavesTheValueAlone(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'USD', 'Dollar', '$', true, null));

        self::assertNull($repo->updated[0]->decimalPlaces);
        self::assertSame(0, $checker->calls);
    }

    #[Test]
    public function update_failsClosedWhenNoUsageCheckerIsBound(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), null);

        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 3));
            self::fail('precision change must be refused without a checker');
        } catch (CurrencyPrecisionLockedException) {
        }
        try {
            $service->update(new UpdateCurrencyCommand(1, 'USX', 'US Dollar', '$', true, 2));
            self::fail('code change must be refused without a checker');
        } catch (CurrencyPrecisionLockedException) {
        }

        self::assertSame([], $repo->updated);
    }

    #[Test]
    public function update_withoutACheckerStillAllowsFirstTimeSetup(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', null)]), null);

        $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 2));

        self::assertCount(1, $repo->updated);
    }

    #[Test]
    public function update_failsClosedWhenTheUsageCheckThrows(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            new ThrowingUsageChecker(),
        );

        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 3));
            self::fail('a failing usage check must abort the update');
        } catch (\RuntimeException) {
        }

        self::assertSame([], $repo->updated);
    }

    #[Test]
    public function update_sameValueIsNotARestrictedChange(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'USD', 'US Dollar', '$', true, 2));

        self::assertCount(1, $repo->updated);
        self::assertSame(0, $checker->calls);
    }

    private static function currency(int $id, string $code, ?int $decimalPlaces): CurrencyDTO
    {
        return new CurrencyDTO(
            id: $id,
            code: $code,
            name: $code,
            symbol: $code,
            isActive: true,
            displayOrder: 1,
            createdAt: '2026-01-01 00:00:00',
            updatedAt: null,
            translatedName: null,
            languageId: null,
            decimalPlaces: $decimalPlaces,
        );
    }
}

final class FakeUsageChecker implements CurrencyFinancialUsageCheckerInterface
{
    public int $calls = 0;

    public function __construct(private readonly bool $used) {}

    public function isUsedFinancially(int $currencyId, string $currencyCode): bool
    {
        $this->calls++;

        return $this->used;
    }
}

final class ThrowingUsageChecker implements CurrencyFinancialUsageCheckerInterface
{
    public function isUsedFinancially(int $currencyId, string $currencyCode): bool
    {
        throw new \RuntimeException('financial tables unreadable');
    }
}

final class FakeCommandRepository implements CurrencyCommandRepositoryInterface
{
    /** @var list<CreateCurrencyCommand> */
    public array $created = [];

    /** @var list<UpdateCurrencyCommand> */
    public array $updated = [];

    public function create(CreateCurrencyCommand $command): CurrencyDTO
    {
        $this->created[] = $command;

        return self::dto(99, $command->code, $command->decimalPlaces);
    }

    public function update(UpdateCurrencyCommand $command): CurrencyDTO
    {
        $this->updated[] = $command;

        return self::dto($command->id, $command->code, $command->decimalPlaces);
    }

    public function updateStatus(UpdateCurrencyStatusCommand $command): CurrencyDTO
    {
        throw new \LogicException('not used');
    }

    public function reorder(int $id, int $newOrder): void
    {
        throw new \LogicException('not used');
    }

    public function upsertTranslation(UpsertCurrencyTranslationCommand $command): CurrencyTranslationDTO
    {
        throw new \LogicException('not used');
    }

    public function deleteTranslation(DeleteCurrencyTranslationCommand $command): void
    {
        throw new \LogicException('not used');
    }

    private static function dto(int $id, string $code, ?int $decimalPlaces): CurrencyDTO
    {
        return new CurrencyDTO($id, $code, $code, $code, true, 1, '2026-01-01 00:00:00', null, null, null, $decimalPlaces);
    }
}

final class FakeQueryReader implements CurrencyQueryReaderInterface
{
    /** @param list<CurrencyDTO> $rows */
    public function __construct(private readonly array $rows = []) {}

    public function findById(int $id, ?int $languageId = null): ?CurrencyDTO
    {
        foreach ($this->rows as $row) {
            if ($row->id === $id) {
                return $row;
            }
        }

        return null;
    }

    public function findByCode(string $code, ?int $languageId = null): ?CurrencyDTO
    {
        foreach ($this->rows as $row) {
            if ($row->code === $code) {
                return $row;
            }
        }

        return null;
    }

    public function listCurrencies(int $page, int $perPage, ?string $globalSearch, array $columnFilters, ?int $languageId = null): array
    {
        throw new \LogicException('not used');
    }

    public function listActiveCurrencies(?int $languageId = null): array
    {
        throw new \LogicException('not used');
    }

    public function findTranslation(int $currencyId, int $languageId): ?CurrencyTranslationDTO
    {
        throw new \LogicException('not used');
    }

    public function listTranslationsForCurrencyPaginated(int $currencyId, int $page, int $perPage, ?string $globalSearch, array $columnFilters): array
    {
        throw new \LogicException('not used');
    }

    public function maxDisplayOrder(): int
    {
        throw new \LogicException('not used');
    }
}
