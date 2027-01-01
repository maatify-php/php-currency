#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Deterministic, non-executing Composer technical boundary check for require.php
 * (CI_WORKFLOW_STANDARD §7.1). Uses Composer's own Semver implementation from
 * an integrity-pinned composer.phar; never installs or runs a rejected interpreter.
 *
 * Usage:
 *   COMPOSER_PHAR=/path/to/composer.phar php scripts/check-php-constraint.php
 */

$composerPhar = getenv('COMPOSER_PHAR');
if (!is_string($composerPhar) || $composerPhar === '' || !is_file($composerPhar)) {
    fwrite(STDERR, 'FAIL: COMPOSER_PHAR must point to an existing composer.phar' . PHP_EOL);
    exit(1);
}

$realPhar = realpath($composerPhar);
if ($realPhar === false) {
    fwrite(STDERR, 'FAIL: Cannot resolve COMPOSER_PHAR path' . PHP_EOL);
    exit(1);
}

require 'phar://' . $realPhar . '/vendor/autoload.php';

if (!class_exists(Composer\Semver\Semver::class)) {
    fwrite(STDERR, 'FAIL: Composer Semver is unavailable inside the provided phar' . PHP_EOL);
    exit(1);
}

$manifestPath = dirname(__DIR__) . '/composer.json';
$manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
$constraint = $manifest['require']['php'] ?? null;

if (!is_string($constraint) || trim($constraint) === '') {
    fwrite(STDERR, 'FAIL: composer.json has no require.php constraint' . PHP_EOL);
    exit(1);
}

// Repository-specific technical bounds derived from composer.json ("^8.4"):
// accept the declared minimum and every currently released supported minor;
// reject versions below the declared minimum and outside the 8.x boundary.
$expectedAccepted = ['8.4.0', '8.4.1', '8.5.0', '8.6.0'];
$expectedRejected = ['8.3.99', '9.0.0'];

$errors = [];
foreach ($expectedAccepted as $version) {
    if (!Composer\Semver\Semver::satisfies($version, $constraint)) {
        $errors[] = sprintf('expected ACCEPT for %s against "%s"', $version, $constraint);
    }
}
foreach ($expectedRejected as $version) {
    if (Composer\Semver\Semver::satisfies($version, $constraint)) {
        $errors[] = sprintf('expected REJECT for %s against "%s"', $version, $constraint);
    }
}

if ($errors !== []) {
    fwrite(STDERR, 'FAIL: require.php technical boundary mismatch:' . PHP_EOL . ' - ' . implode(PHP_EOL . ' - ', $errors) . PHP_EOL);
    exit(1);
}

echo sprintf(
    'Verified require.php "%s": accepts [%s], rejects [%s] using Composer Semver',
    $constraint,
    implode(', ', $expectedAccepted),
    implode(', ', $expectedRejected),
) . PHP_EOL;
