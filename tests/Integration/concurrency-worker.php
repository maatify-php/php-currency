<?php

/**
 * Worker process for Integration concurrency verification.
 *
 * Each worker waits for a shared barrier file after announcing readiness, then
 * executes one public service operation against the shared disposable MySQL
 * database and reports its result through its exit code.
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Exception\CurrencyPersistenceException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use PDOException;

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(2);
};

$waitForFile = static function (string $path, float $timeoutSeconds = 20.0): void {
    $deadline = microtime(true) + $timeoutSeconds;
    while (!is_file($path)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Timed out waiting for file: ' . $path);
        }
        usleep(2000);
    }
};

/**
 * Simulates the documented Host retry boundary for MySQL deadlocks
 * (SQLSTATE 40001, driver code 1213) surfaced by concurrent operations.
 *
 * @template T
 * @param callable(): T $operation
 * @return T
 */
function runWithDeadlockRetry(callable $operation): mixed
{
    for ($attempt = 1; $attempt <= 10; $attempt++) {
        try {
            return $operation();
        } catch (Throwable $e) {
            $previous = $e instanceof CurrencyPersistenceException ? $e->getPrevious() : null;
            $errorInfo = $previous instanceof PDOException ? $previous->errorInfo : null;
            $isDeadlock = is_array($errorInfo)
                && ($errorInfo[0] ?? null) === '40001'
                && ($errorInfo[1] ?? null) === 1213;
            if (!$isDeadlock || $attempt === 10) {
                throw $e;
            }
            usleep(random_int(1000, 20000));
        }
    }

    throw new RuntimeException('Deadlock retry loop ended unexpectedly.');
}

$argv = $_SERVER['argv'] ?? [];
if (!is_array($argv)) {
    $fail('Worker arguments are unavailable.');
}
$cliArgs = [];
foreach ($argv as $value) {
    if (is_string($value)) {
        $cliArgs[] = $value;
    }
}

$mode = $cliArgs[1] ?? '';
$firstArg = $cliArgs[2] ?? '';
$secondArg = $cliArgs[3] ?? '';
$thirdArg = $cliArgs[4] ?? '';

$setting = static function (string $name): string {
    $value = getenv($name);
    if (!is_string($value) || $value === '') {
        throw new RuntimeException('Missing required environment variable: ' . $name);
    }

    return $value;
};

$ready = getenv('CONCURRENCY_READY');
if (is_string($ready) && $ready !== '') {
    if (file_put_contents($ready, (string) getmypid()) === false) {
        throw new RuntimeException('Unable to write worker readiness marker.');
    }
}

$barrier = getenv('CONCURRENCY_BARRIER');
if (is_string($barrier) && $barrier !== '') {
    $waitForFile($barrier);
}

try {
    $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Package autoloader is missing: ' . $autoload);
    }
    require $autoload;

    $pdo = new PDO(
        $setting('CURRENCY_INTEGRATION_DB_DSN'),
        $setting('CURRENCY_INTEGRATION_DB_USER'),
        $setting('CURRENCY_INTEGRATION_DB_PASSWORD'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );

    $reader = new PdoCurrencyQueryReader($pdo);
    $repository = new PdoCurrencyCommandRepository($pdo, $reader);

    if ($mode === 'hold-update') {
        $currencyId = (int) $firstArg;
        $signal = $setting('CONCURRENCY_SIGNAL');
        $release = $setting('CONCURRENCY_RELEASE');
        $usageChecker = new class ($signal, $release) implements CurrencyFinancialUsageCheckerInterface {
            public function __construct(
                private readonly string $signal,
                private readonly string $release,
            ) {}

            public function isUsedFinancially(int $currencyId, string $currencyCode): bool
            {
                if (file_put_contents($this->signal, (string) getmypid()) === false) {
                    throw new RuntimeException('Unable to write usage-check signal marker.');
                }
                $deadline = microtime(true) + 20.0;
                while (!is_file($this->release)) {
                    if (microtime(true) >= $deadline) {
                        throw new RuntimeException('Timed out waiting for the lock release marker.');
                    }
                    usleep(2000);
                }

                return false;
            }
        };
        $commands = new CurrencyCommandService($repository, $reader, $usageChecker);
        $updated = $commands->update(new UpdateCurrencyCommand($currencyId, 'USD', '$', true, 3));
        echo "OK hold-update {$currencyId} {$updated->decimalPlaces}\n";
    } elseif ($mode === 'create') {
        $commands = new CurrencyCommandService($repository, $reader, null);
        $created = runWithDeadlockRetry(static fn() => $commands->create(new CreateCurrencyCommand($firstArg, '$', 2)));
        echo "OK create {$created->code} {$created->id} {$created->displayOrder}\n";
    } elseif ($mode === 'reorder') {
        $currencyId = (int) $firstArg;
        $newOrder = (int) $secondArg;
        $commands = new CurrencyCommandService($repository, $reader, null);
        runWithDeadlockRetry(static function () use ($commands, $currencyId, $newOrder): bool {
            $commands->reorder($currencyId, $newOrder);

            return true;
        });
        echo "OK reorder {$currencyId} {$newOrder}\n";
    } elseif ($mode === 'update') {
        $currencyId = (int) $firstArg;
        $unusedChecker = new class implements CurrencyFinancialUsageCheckerInterface {
            public function isUsedFinancially(int $currencyId, string $currencyCode): bool
            {
                return false;
            }
        };
        $commands = new CurrencyCommandService($repository, $reader, $unusedChecker);
        $updated = $commands->update(new UpdateCurrencyCommand($currencyId, $secondArg, $thirdArg, true, 2));
        echo "OK update {$currencyId} {$updated->symbol}\n";
    } else {
        throw new RuntimeException('Unknown concurrency worker mode: ' . $mode);
    }

    $done = getenv('CONCURRENCY_DONE');
    if (is_string($done) && $done !== '') {
        if (file_put_contents($done, (string) getmypid()) === false) {
            throw new RuntimeException('Unable to write worker done marker.');
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e) . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
