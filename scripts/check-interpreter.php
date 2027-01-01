#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Fail-closed verification of the actual installed PHP interpreter (CI_WORKFLOW_STANDARD §7.1).
 *
 * Usage:
 *   php scripts/check-interpreter.php [expected-major.minor] [--require-stable]
 *
 * Records the installed patch in GITHUB_OUTPUT and GITHUB_STEP_SUMMARY when present.
 * Matrix labels and setup inputs are never accepted as evidence.
 */

$expectedMinor = $argv[1] ?? '';
$requireStable = in_array('--require-stable', $argv, true);

if (!preg_match('/^(\d+\.\d+)\.(\d+)(?:-(alpha\d*|beta\d*|RC\d*|dev))?$/i', PHP_VERSION, $matches)) {
    fwrite(STDERR, 'FAIL: Cannot determine installed PHP patch from PHP_VERSION=' . PHP_VERSION . PHP_EOL);
    exit(1);
}

$installedMinor = $matches[1];
$patch = $matches[2];
$prerelease = $matches[3] ?? '';

if ($expectedMinor !== '' && $installedMinor !== $expectedMinor) {
    fwrite(STDERR, sprintf(
        'FAIL: Expected PHP %s but installed interpreter is %s (patch %s)%s',
        $expectedMinor,
        PHP_VERSION,
        $patch,
        PHP_EOL,
    ));
    exit(1);
}

if ($requireStable && $prerelease !== '') {
    fwrite(STDERR, 'FAIL: Qualifying lane requires a Stable PHP patch, got ' . PHP_VERSION . PHP_EOL);
    exit(1);
}

$stability = $prerelease === '' ? 'stable' : 'non-stable (' . $prerelease . ')';
$line = sprintf(
    'Verified PHP interpreter: %s (minor %s, patch %s, %s)',
    PHP_VERSION,
    $installedMinor,
    $patch,
    $stability,
);

echo $line . PHP_EOL;

$githubOutput = getenv('GITHUB_OUTPUT');
if (is_string($githubOutput) && $githubOutput !== '') {
    file_put_contents($githubOutput, 'php_patch=' . PHP_VERSION . PHP_EOL, FILE_APPEND);
}

$githubSummary = getenv('GITHUB_STEP_SUMMARY');
if (is_string($githubSummary) && $githubSummary !== '') {
    file_put_contents($githubSummary, $line . PHP_EOL, FILE_APPEND);
}
