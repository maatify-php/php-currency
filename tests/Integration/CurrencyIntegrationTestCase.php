<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Shared integration harness for real MySQL tests.
 *
 * The disposable database and schema are provisioned by
 * scripts/with-integration-db.sh; each test starts from clean package tables
 * and removes its rows again on teardown.
 */
abstract class CurrencyIntegrationTestCase extends TestCase
{
    protected PDO $pdo;

    protected PdoCurrencyQueryReader $reader;

    protected PdoCurrencyCommandRepository $commandRepository;

    protected CurrencyQueryService $queries;

    protected CurrencyCommandService $commands;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = new PDO(
            self::env('CURRENCY_INTEGRATION_DB_DSN'),
            self::env('CURRENCY_INTEGRATION_DB_USER'),
            self::env('CURRENCY_INTEGRATION_DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->cleanTables();

        $this->reader = new PdoCurrencyQueryReader($this->pdo);
        $this->commandRepository = new PdoCurrencyCommandRepository($this->pdo, $this->reader);
        $this->queries = new CurrencyQueryService(
            $this->reader,
            new PdoCurrencyDropdownQuery($this->pdo),
            new PdoCurrencyDecimalPlacesReader($this->pdo),
        );
        $this->commands = new CurrencyCommandService($this->commandRepository, $this->reader, $this->usageChecker());
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo) && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        if (isset($this->pdo)) {
            $this->cleanTables();
        }

        parent::tearDown();
    }

    protected function usageChecker(bool $used = false): CurrencyFinancialUsageCheckerInterface
    {
        return new class ($used) implements CurrencyFinancialUsageCheckerInterface {
            public function __construct(private readonly bool $used) {}

            public function isUsedFinancially(int $currencyId, string $currencyCode): bool
            {
                return $this->used;
            }
        };
    }

    protected function serviceWithUsageChecker(bool $used): CurrencyCommandService
    {
        return new CurrencyCommandService($this->commandRepository, $this->reader, $this->usageChecker($used));
    }

    protected function serviceWithoutUsageChecker(): CurrencyCommandService
    {
        return new CurrencyCommandService($this->commandRepository, $this->reader, null);
    }

    protected static function env(string $name): string
    {
        $value = getenv($name);
        if (!is_string($value) || $value === '') {
            throw new RuntimeException(
                "{$name} is required for Integration tests; run scripts/with-integration-db.sh.",
            );
        }

        return $value;
    }

    private function cleanTables(): void
    {
        $this->pdo->exec('DELETE FROM `maa_currency_currency_contents`');
        $this->pdo->exec('DELETE FROM `maa_currency_currencies`');
    }
}
