<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Exception\CurrencyInvalidArgumentException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Verifies persistence-backed display-order allocation, moves, clamping, missing targets, and committed visibility on real MySQL.
 */
final class OrderingIntegrationTest extends CurrencyIntegrationTestCase
{
    #[Test]
    public function create_assigns_positions_and_reorder_moves_clamps_and_reports_missing(): void
    {
        $usd = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));
        $gbp = $this->commands->create(new CreateCurrencyCommand('GBP', '£', 2));
        self::assertSame([1, 2, 3], [$usd->displayOrder, $eur->displayOrder, $gbp->displayOrder]);

        $this->commands->reorder($gbp->id, 1);
        self::assertSame(['GBP', 'USD', 'EUR'], $this->orderedCodes());

        // No-op move is a successful true result.
        self::assertTrue($this->commandRepository->reorder($gbp->id, 1));

        // Position above the maximum clamps to the last position.
        self::assertTrue($this->commandRepository->reorder($usd->id, 99));
        self::assertSame(['GBP', 'EUR', 'USD'], $this->orderedCodes());

        // Missing target is reported as false by the repository and NotFound by the service.
        self::assertFalse($this->commandRepository->reorder(999999, 1));

        try {
            $this->commands->reorder(999999, 1);
            self::fail('Reordering a missing target must throw.');
        } catch (CurrencyNotFoundException $e) {
            self::assertNotSame('', $e->getMessage());
        }

        $this->expectException(CurrencyInvalidArgumentException::class);
        $this->commands->reorder($gbp->id, 0);
    }

    #[Test]
    public function committed_ordering_is_visible_from_a_fresh_connection(): void
    {
        $usd = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $eur = $this->commands->create(new CreateCurrencyCommand('EUR', '€', 2));
        $this->commands->reorder($eur->id, 1);

        $fresh = new \PDO(
            self::env('CURRENCY_INTEGRATION_DB_DSN'),
            self::env('CURRENCY_INTEGRATION_DB_USER'),
            self::env('CURRENCY_INTEGRATION_DB_PASSWORD'),
            [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
        );
        $stmt = $fresh->prepare('SELECT `code` FROM `maa_currency_currencies` ORDER BY `display_order` ASC, `id` ASC');
        $stmt->execute();
        /** @var list<string> $codes */
        $codes = $stmt->fetchAll(\PDO::FETCH_COLUMN);

        self::assertSame(['EUR', 'USD'], $codes);
        self::assertSame($eur->id, $this->queries->getByCode('EUR')->id);
        self::assertSame($usd->id, $this->queries->getByCode('USD')->id);
    }

    /**
     * @return list<string>
     */
    private function orderedCodes(): array
    {
        return array_map(
            static fn($item): string => $item->code,
            $this->queries->dropdownListAll()->items,
        );
    }
}
