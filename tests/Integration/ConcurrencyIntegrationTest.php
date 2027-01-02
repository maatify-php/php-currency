<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Integration;

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\DTO\CurrencyDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * Real-MySQL concurrency verification for ordering allocation, reorder, and
 * locked currency writes (Testing Standard §3.4; Package Building §25).
 */
final class ConcurrencyIntegrationTest extends CurrencyIntegrationTestCase
{
    #[Test]
    public function concurrent_standalone_creates_on_empty_scope_allocate_unique_contiguous_positions(): void
    {
        $results = $this->runConcurrentWorkers('create', [['CAA'], ['CAB'], ['CAC'], ['CAD']]);

        $this->assertWorkersSucceeded($results);
        $currencies = $this->orderedCurrencies();
        self::assertCount(4, $currencies);
        self::assertSame([1, 2, 3, 4], $this->displayOrders($currencies));
        self::assertSame(['CAA', 'CAB', 'CAC', 'CAD'], $this->sortedCodes($currencies));
    }

    #[Test]
    public function concurrent_standalone_creates_on_existing_scope_allocate_unique_contiguous_positions(): void
    {
        $seed = $this->commands->create(new CreateCurrencyCommand('SDA', '$', 2));
        self::assertSame(1, $seed->displayOrder);

        $results = $this->runConcurrentWorkers('create', [['CBA'], ['CBB'], ['CBC'], ['CBD']]);

        $this->assertWorkersSucceeded($results);
        $currencies = $this->orderedCurrencies();
        self::assertCount(5, $currencies);
        self::assertSame([1, 2, 3, 4, 5], $this->displayOrders($currencies));
        self::assertSame(['CBA', 'CBB', 'CBC', 'CBD', 'SDA'], $this->sortedCodes($currencies));
    }

    #[Test]
    public function concurrent_reorders_preserve_a_unique_contiguous_sequence(): void
    {
        $currencies = [];
        foreach (['RAA', 'RAB', 'RAC', 'RAD'] as $code) {
            $currencies[] = $this->commands->create(new CreateCurrencyCommand($code, '$', 2));
        }
        $targets = [
            [(string) $currencies[0]->id, '3'],
            [(string) $currencies[1]->id, '1'],
            [(string) $currencies[2]->id, '4'],
            [(string) $currencies[3]->id, '2'],
        ];

        $results = $this->runConcurrentWorkers('reorder', $targets);

        $this->assertWorkersSucceeded($results);
        $after = $this->orderedCurrencies();
        self::assertCount(4, $after);
        self::assertSame([1, 2, 3, 4], $this->displayOrders($after));
        self::assertSame(['RAA', 'RAB', 'RAC', 'RAD'], $this->sortedCodes($after));
    }

    #[Test]
    public function concurrent_updates_on_one_currency_are_serialized_by_the_locked_write_scope(): void
    {
        $currency = $this->commands->create(new CreateCurrencyCommand('USD', '$', 2));
        $workspace = $this->makeWorkspace();
        $barrierA = $workspace . '/barrier-a';
        $barrierB = $workspace . '/barrier-b';
        $readyA = $workspace . '/ready-a';
        $readyB = $workspace . '/ready-b';
        $signal = $workspace . '/signal';
        $release = $workspace . '/release';
        $doneA = $workspace . '/done-a';
        $doneB = $workspace . '/done-b';
        $workerA = null;
        $workerB = null;

        try {
            $workerA = $this->startWorker('hold-update', [(string) $currency->id], 'hold-update', [
                'CONCURRENCY_READY' => $readyA,
                'CONCURRENCY_BARRIER' => $barrierA,
                'CONCURRENCY_DONE' => $doneA,
                'CONCURRENCY_SIGNAL' => $signal,
                'CONCURRENCY_RELEASE' => $release,
            ]);
            $this->waitForFiles([$readyA], 15.0);
            $this->writeMarker($barrierA);
            $this->waitForFiles([$signal], 15.0);

            $workerB = $this->startWorker('update', [(string) $currency->id, 'USD', 'S2'], 'update', [
                'CONCURRENCY_READY' => $readyB,
                'CONCURRENCY_BARRIER' => $barrierB,
                'CONCURRENCY_DONE' => $doneB,
            ]);
            $this->waitForFiles([$readyB], 15.0);
            $this->writeMarker($barrierB);
            usleep(500000);
            self::assertFileDoesNotExist(
                $doneB,
                'The second writer must wait while the first writer holds the currency row lock.',
            );

            $this->writeMarker($release);
            $resultA = $this->finishWorker($workerA);
            $workerA = null;
            $resultB = $this->finishWorker($workerB);
            $workerB = null;
            $this->assertWorkersSucceeded([$resultA, $resultB]);
            self::assertFileExists($doneA);
            self::assertFileExists($doneB);

            $current = $this->queries->getById($currency->id, null);
            self::assertSame('S2', $current->symbol);
            self::assertSame(2, $current->decimalPlaces);
        } finally {
            $this->writeMarker($release);
            $this->terminateWorker($workerA);
            $this->terminateWorker($workerB);
            $this->removeWorkspace($workspace);
        }
    }

    /**
     * @param list<list<string>> $argumentsList
     * @return list<array{label: string, exitCode: int, stdout: string, stderr: string}>
     */
    private function runConcurrentWorkers(string $mode, array $argumentsList): array
    {
        $workspace = $this->makeWorkspace();
        $barrier = $workspace . '/barrier';
        $workers = [];
        $readyFiles = [];

        try {
            foreach ($argumentsList as $index => $arguments) {
                $ready = $workspace . '/ready-' . $index;
                $readyFiles[] = $ready;
                $workers[] = $this->startWorker($mode, $arguments, $mode . '-' . $index, [
                    'CONCURRENCY_READY' => $ready,
                    'CONCURRENCY_BARRIER' => $barrier,
                ]);
            }
            $this->waitForFiles($readyFiles, 15.0);
            $this->writeMarker($barrier);

            $results = [];
            foreach ($workers as $worker) {
                $results[] = $this->finishWorker($worker);
            }
            $workers = [];

            return $results;
        } finally {
            foreach ($workers as $worker) {
                $this->terminateWorker($worker);
            }
            $this->removeWorkspace($workspace);
        }
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $env
     * @return array{label: string, process: resource, stdout: resource, stderr: resource}
     */
    private function startWorker(string $mode, array $args, string $label, array $env): array
    {
        $command = [PHP_BINARY, __DIR__ . '/concurrency-worker.php', $mode, ...$args];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $environment = getenv();
        $process = proc_open(
            $command,
            $descriptors,
            $pipes,
            dirname(__DIR__, 2),
            array_merge($environment, $env),
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start concurrency worker: ' . $label);
        }
        if (!isset($pipes[0], $pipes[1], $pipes[2]) || !is_resource($pipes[0]) || !is_resource($pipes[1]) || !is_resource($pipes[2])) {
            proc_terminate($process);
            proc_close($process);
            throw new RuntimeException('Concurrency worker pipes are unavailable: ' . $label);
        }
        fclose($pipes[0]);

        return [
            'label' => $label,
            'process' => $process,
            'stdout' => $pipes[1],
            'stderr' => $pipes[2],
        ];
    }

    /**
     * @param array{label: string, process: resource, stdout: resource, stderr: resource} $worker
     * @return array{label: string, exitCode: int, stdout: string, stderr: string}
     */
    private function finishWorker(array $worker): array
    {
        $stdout = stream_get_contents($worker['stdout']);
        $stderr = stream_get_contents($worker['stderr']);
        fclose($worker['stdout']);
        fclose($worker['stderr']);
        $exitCode = proc_close($worker['process']);

        return [
            'label' => $worker['label'],
            'exitCode' => $exitCode,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }

    /**
     * @param array{label: string, process: resource, stdout: resource, stderr: resource}|null $worker
     */
    private function terminateWorker(?array $worker): void
    {
        if ($worker === null) {
            return;
        }
        if (is_resource($worker['process'])) {
            proc_terminate($worker['process']);
            proc_close($worker['process']);
        }
        if (is_resource($worker['stdout'])) {
            fclose($worker['stdout']);
        }
        if (is_resource($worker['stderr'])) {
            fclose($worker['stderr']);
        }
    }

    /**
     * @param list<array{label: string, exitCode: int, stdout: string, stderr: string}> $results
     */
    private function assertWorkersSucceeded(array $results): void
    {
        foreach ($results as $result) {
            self::assertSame(
                0,
                $result['exitCode'],
                sprintf(
                    'Concurrency worker %s failed (exit %d): %s%s',
                    $result['label'],
                    $result['exitCode'],
                    $result['stderr'],
                    $result['stdout'],
                ),
            );
        }
    }

    /**
     * @param list<string> $paths
     */
    private function waitForFiles(array $paths, float $timeoutSeconds): void
    {
        $deadline = microtime(true) + $timeoutSeconds;
        foreach ($paths as $path) {
            while (!is_file($path)) {
                if (microtime(true) >= $deadline) {
                    throw new RuntimeException('Timed out waiting for concurrency marker: ' . $path);
                }
                usleep(5000);
            }
        }
    }

    private function writeMarker(string $path): void
    {
        if (file_put_contents($path, '1') === false) {
            throw new RuntimeException('Unable to write concurrency marker: ' . $path);
        }
    }

    private function makeWorkspace(): string
    {
        $workspace = sys_get_temp_dir() . '/maatify-currency-concurrency-' . bin2hex(random_bytes(8));
        if (!mkdir($workspace, 0700, true)) {
            throw new RuntimeException('Unable to create concurrency workspace: ' . $workspace);
        }

        return $workspace;
    }

    private function removeWorkspace(string $workspace): void
    {
        $files = glob($workspace . '/*');
        if (is_array($files)) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
        if (is_dir($workspace)) {
            rmdir($workspace);
        }
    }

    /**
     * @return list<CurrencyDTO>
     */
    private function orderedCurrencies(): array
    {
        return $this->queries->paginateCurrencies(
            new CurrencyListCriteriaDTO(),
            new PageRequest(perPage: 200),
        )->data;
    }

    /**
     * @param list<CurrencyDTO> $currencies
     * @return list<int>
     */
    private function displayOrders(array $currencies): array
    {
        return array_map(static fn(CurrencyDTO $currency): int => $currency->displayOrder, $currencies);
    }

    /**
     * @param list<CurrencyDTO> $currencies
     * @return list<string>
     */
    private function sortedCodes(array $currencies): array
    {
        $codes = array_map(static fn(CurrencyDTO $currency): string => $currency->code, $currencies);
        sort($codes);

        return $codes;
    }
}
