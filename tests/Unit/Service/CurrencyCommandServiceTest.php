<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Service;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Repository\CurrencyCommandRepositoryInterface;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Repository\CurrencyQueryReaderInterface;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\Currency\DTO\CurrencyContentDTO;
use Maatify\Currency\Exception\CurrencyCodeAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use Maatify\PhpPersistence\Pagination\DTO\PageResultDTO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurrencyCommandService::class)]
/**
 * Unit coverage for command service validation, financial protection, content orchestration, and reorder delegation.
 */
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
        $reader = new FakeQueryReader();
        $repo = new FakeCommandRepository($reader);
        $service = new CurrencyCommandService($repo, $reader, null);

        $service->create(new CreateCurrencyCommand('jpy', '¥', $precision));

        self::assertCount(1, $repo->created);
        self::assertSame('JPY', $repo->created[0]->code);
        self::assertSame($precision, $repo->created[0]->decimalPlaces);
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

        $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));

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
            $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 3));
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

        $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 3));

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
            $service->update(new UpdateCurrencyCommand(1, 'USX', '$', true, 2));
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

        $service->update(new UpdateCurrencyCommand(1, 'usx', '$', true, 2));

        self::assertSame('USX', $repo->updated[0]->code);
    }

    #[Test]
    public function update_allowsSymbolChangesOnAUsedCurrency(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'usd', 'US$', false, 2));

        self::assertCount(1, $repo->updated);
        self::assertSame(0, $checker->calls);
    }

    #[Test]
    public function update_withNullPrecisionLeavesTheValueAlone(): void
    {
        $checker = new FakeUsageChecker(true);
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), $checker);

        $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, null));

        self::assertNull($repo->updated[0]->decimalPlaces);
        self::assertSame(0, $checker->calls);
    }

    #[Test]
    public function update_failsClosedWhenNoUsageCheckerIsBound(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader([self::currency(1, 'USD', 2)]), null);

        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 3));
            self::fail('precision change must be refused without a checker');
        } catch (CurrencyPrecisionLockedException) {
        }
        try {
            $service->update(new UpdateCurrencyCommand(1, 'USX', '$', true, 2));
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

        $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));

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
            $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 3));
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

        $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));

        self::assertCount(1, $repo->updated);
        self::assertSame(0, $checker->calls);
    }

    // ------------------------------------------------------------------ //
    //  reorder
    // ------------------------------------------------------------------ //

    #[Test]
    public function update_rejectsMissingCurrencyWhenRepositoryHasNoWriteScope(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyNotFoundException::class);
        try {
            $service->update(new UpdateCurrencyCommand(1, 'USD', '$', true, 2));
        } finally {
            self::assertSame([], $repo->updated);
        }
    }

    #[Test]
    public function update_rejectsCodeOwnedByAnotherCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2), self::currency(2, 'EUR', 2)]),
            new FakeUsageChecker(false),
        );

        $this->expectException(CurrencyCodeAlreadyExistsException::class);
        try {
            $service->update(new UpdateCurrencyCommand(1, 'eur', '$', true, 2));
        } finally {
            self::assertSame([], $repo->updated);
        }
    }

    #[Test]
    public function create_rejectsDuplicateCodeBeforePersistence(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService(
            $repo,
            new FakeQueryReader([self::currency(1, 'USD', 2)]),
            null,
        );

        $this->expectException(CurrencyCodeAlreadyExistsException::class);
        try {
            $service->create(new CreateCurrencyCommand('usd', '$', 2));
        } finally {
            self::assertSame([], $repo->created);
        }
    }

    // ------------------------------------------------------------------ //
    //  updateStatus
    // ------------------------------------------------------------------ //

    #[Test]
    public function updateStatus_updatesExistingCurrency(): void
    {
        $reader = new FakeQueryReader([self::currency(1, 'USD', 2)]);
        $repo = new FakeCommandRepository($reader);
        $service = new CurrencyCommandService($repo, $reader, null);

        $updated = $service->updateStatus(new UpdateCurrencyStatusCommand(1, false));

        self::assertCount(1, $repo->statusUpdates);
        self::assertFalse($repo->statusUpdates[0]->isActive);
        self::assertFalse($updated->isActive);
    }

    #[Test]
    public function updateStatus_rejectsMissingCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyNotFoundException::class);
        try {
            $service->updateStatus(new UpdateCurrencyStatusCommand(1, false));
        } finally {
            self::assertSame([], $repo->statusUpdates);
        }
    }

    // ------------------------------------------------------------------ //
    //  reorder
    // ------------------------------------------------------------------ //

    #[Test]
    public function reorder_rejectsNewOrderBelowOne(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyInvalidArgumentException::class);
        try {
            $service->reorder(1, 0);
        } finally {
            self::assertSame([], $repo->reordered);
        }
    }

    #[Test]
    public function reorder_rejectsNonPositiveId(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyInvalidArgumentException::class);
        try {
            $service->reorder(0, 1);
        } finally {
            self::assertSame([], $repo->reordered);
        }
    }

    #[Test]
    public function reorder_delegatesToRepositoryAndAcceptsMovedOrNoopTrue(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $service->reorder(3, 1);

        self::assertSame([[3, 1]], $repo->reordered);
    }

    #[Test]
    public function reorder_throwsNotFoundWhenRepositoryReportsMissingTarget(): void
    {
        $repo = new FakeCommandRepository();
        $repo->reorderResult = false;
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyNotFoundException::class);
        try {
            $service->reorder(9, 1);
        } finally {
            self::assertSame([[9, 1]], $repo->reordered);
        }
    }

    // ------------------------------------------------------------------ //
    //  content CRUD
    // ------------------------------------------------------------------ //

    #[Test]
    public function createContent_createsContentForAnExistingCurrency(): void
    {
        $reader = new FakeQueryReader([self::currency(1, 'USD', 2)]);
        $repo = new FakeCommandRepository($reader);
        $service = new CurrencyCommandService($repo, $reader, null);

        $content = $service->createContent(new CreateCurrencyContentCommand(1, 'ar', 'دولار أمريكي'));

        self::assertCount(1, $repo->createdContents);
        self::assertSame('ar', $repo->createdContents[0]->languageCode);
        self::assertSame(1, $repo->createdContents[0]->currencyId);
        self::assertSame('ar', $content->languageCode);
    }

    #[Test]
    public function createContent_rejectsMissingCurrency(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(\Maatify\Currency\Exception\CurrencyNotFoundException::class);
        try {
            $service->createContent(new CreateCurrencyContentCommand(9, null, 'X'));
        } finally {
            self::assertSame([], $repo->createdContents);
        }
    }

    #[Test]
    public function updateContent_rejectsMissingContent(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyContentNotFoundException::class);
        try {
            $service->updateContent(new UpdateCurrencyContentCommand(5, 'New'));
        } finally {
            self::assertSame([], $repo->updatedContents);
        }
    }

    #[Test]
    public function updateContent_updatesExistingContent(): void
    {
        $content = new CurrencyContentDTO(5, 1, null, 'Old', '2026-01-01 00:00:00', null);
        $reader = new FakeQueryReader([], [$content]);
        $repo = new FakeCommandRepository($reader);
        $service = new CurrencyCommandService($repo, $reader, null);

        $updated = $service->updateContent(new UpdateCurrencyContentCommand(5, 'New'));

        self::assertCount(1, $repo->updatedContents);
        self::assertSame('New', $updated->name);
    }

    #[Test]
    public function deleteContent_rejectsMissingContent(): void
    {
        $repo = new FakeCommandRepository();
        $service = new CurrencyCommandService($repo, new FakeQueryReader(), null);

        $this->expectException(CurrencyContentNotFoundException::class);
        try {
            $service->deleteContent(new DeleteCurrencyContentCommand(5));
        } finally {
            self::assertSame([], $repo->deletedContents);
        }
    }

    #[Test]
    public function deleteContent_deletesExistingContent(): void
    {
        $repo = new FakeCommandRepository();
        $content = new CurrencyContentDTO(5, 1, 'ar', 'Name', '2026-01-01 00:00:00', null);
        $service = new CurrencyCommandService($repo, new FakeQueryReader([], [$content]), null);

        $service->deleteContent(new DeleteCurrencyContentCommand(5));

        self::assertSame([5], $repo->deletedContents);
    }

    private static function currency(int $id, string $code, ?int $decimalPlaces): CurrencyDTO
    {
        return new CurrencyDTO(
            id: $id,
            code: $code,
            symbol: $code,
            isActive: true,
            displayOrder: 1,
            createdAt: '2026-01-01 00:00:00',
            updatedAt: null,
            name: $code,
            languageCode: null,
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

    /** @var list<CreateCurrencyContentCommand> */
    public array $createdContents = [];

    /** @var list<UpdateCurrencyContentCommand> */
    public array $updatedContents = [];

    /** @var list<UpdateCurrencyStatusCommand> */
    public array $statusUpdates = [];

    /** @var list<int> */
    public array $deletedContents = [];

    /** @var list<array{int, int}> */
    public array $reordered = [];

    public bool $reorderResult = true;

    public function __construct(private readonly ?FakeQueryReader $reader = null) {}

    public function create(CreateCurrencyCommand $command): int
    {
        $this->created[] = $command;
        $currency = self::dto(99, $command->code, $command->decimalPlaces, $command->isActive);
        $this->reader?->saveCurrency($currency);

        return 99;
    }

    public function update(UpdateCurrencyCommand $command): bool
    {
        $this->updated[] = $command;
        $existing = $this->reader?->findById($command->id);
        if ($existing !== null) {
            $this->reader->saveCurrency(new CurrencyDTO(
                $command->id,
                $command->code,
                $command->symbol,
                $command->isActive,
                $existing->displayOrder,
                $existing->createdAt,
                '2026-01-02 00:00:00',
                $existing->name,
                $existing->languageCode,
                $command->decimalPlaces ?? $existing->decimalPlaces,
            ));
        }

        return true;
    }

    public function updateStatus(UpdateCurrencyStatusCommand $command): bool
    {
        $this->statusUpdates[] = $command;
        $existing = $this->reader?->findById($command->id);
        if ($existing !== null) {
            $this->reader->saveCurrency(new CurrencyDTO(
                $command->id,
                $existing->code,
                $existing->symbol,
                $command->isActive,
                $existing->displayOrder,
                $existing->createdAt,
                '2026-01-02 00:00:00',
                $existing->name,
                $existing->languageCode,
                $existing->decimalPlaces,
            ));
        }

        return true;
    }

    public function reorder(int $id, int $newOrder): bool
    {
        $this->reordered[] = [$id, $newOrder];

        return $this->reorderResult;
    }

    public function createContent(CreateCurrencyContentCommand $command): int
    {
        $this->createdContents[] = $command;
        $this->reader?->saveContent(
            new CurrencyContentDTO(5, $command->currencyId, $command->languageCode, $command->name, '2026-01-01 00:00:00', null),
        );

        return 5;
    }

    public function updateContent(UpdateCurrencyContentCommand $command): bool
    {
        $this->updatedContents[] = $command;
        $existing = $this->reader?->findContentById($command->contentId);
        if ($existing !== null) {
            $this->reader->saveContent(new CurrencyContentDTO(
                $command->contentId,
                $existing->currencyId,
                $existing->languageCode,
                $command->name,
                $existing->createdAt,
                '2026-01-02 00:00:00',
            ));
        }

        return true;
    }

    public function deleteContent(DeleteCurrencyContentCommand $command): bool
    {
        $this->deletedContents[] = $command->contentId;
        $this->reader?->removeContent($command->contentId);

        return true;
    }

    private static function dto(int $id, string $code, ?int $decimalPlaces, bool $isActive = true): CurrencyDTO
    {
        return new CurrencyDTO($id, $code, $code, $isActive, 1, '2026-01-01 00:00:00', null, null, null, $decimalPlaces);
    }
}

final class FakeQueryReader implements CurrencyQueryReaderInterface
{
    /**
     * @param list<CurrencyDTO> $rows
     * @param list<CurrencyContentDTO> $contents
     */
    public function __construct(
        private array $rows = [],
        private array $contents = [],
    ) {}

    public function saveCurrency(CurrencyDTO $currency): void
    {
        foreach ($this->rows as $index => $row) {
            if ($row->id === $currency->id) {
                $this->rows[$index] = $currency;

                return;
            }
        }

        $this->rows[] = $currency;
    }

    public function saveContent(CurrencyContentDTO $content): void
    {
        foreach ($this->contents as $index => $row) {
            if ($row->id === $content->id) {
                $this->contents[$index] = $content;

                return;
            }
        }

        $this->contents[] = $content;
    }

    public function removeContent(int $contentId): void
    {
        $this->contents = array_values(array_filter(
            $this->contents,
            static fn(CurrencyContentDTO $content): bool => $content->id !== $contentId,
        ));
    }

    public function findById(int $id, ?string $languageCode = null): ?CurrencyDTO
    {
        foreach ($this->rows as $row) {
            if ($row->id === $id) {
                return $row;
            }
        }

        return null;
    }

    public function findByCode(string $code, ?string $languageCode = null): ?CurrencyDTO
    {
        foreach ($this->rows as $row) {
            if ($row->code === $code) {
                return $row;
            }
        }

        return null;
    }

    public function paginateCurrencies(CurrencyListCriteriaDTO $criteria, PageRequest $request): PageResultDTO
    {
        throw new \LogicException('not used');
    }

    public function listActiveCurrencies(?string $languageCode = null): array
    {
        throw new \LogicException('not used');
    }

    public function findContent(int $currencyId, ?string $languageCode): ?CurrencyContentDTO
    {
        foreach ($this->contents as $content) {
            if ($content->currencyId === $currencyId && $content->languageCode === $languageCode) {
                return $content;
            }
        }

        return null;
    }

    public function findContentById(int $contentId): ?CurrencyContentDTO
    {
        foreach ($this->contents as $content) {
            if ($content->id === $contentId) {
                return $content;
            }
        }

        return null;
    }

    public function paginateContentsForCurrency(int $currencyId, CurrencyContentListCriteriaDTO $criteria, PageRequest $request): PageResultDTO
    {
        throw new \LogicException('not used');
    }

    public function maxDisplayOrder(): int
    {
        throw new \LogicException('not used');
    }
}
