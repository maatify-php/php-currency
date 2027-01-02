<?php

declare(strict_types=1);

/**
 * Published Artifact Verification (PAV) for an externally published exact
 * version and its release-qualified SHA (CI Workflow Standard §2.6).
 *
 * Installs the exact version in a clean isolated Composer root, verifies the
 * observed dist installation and package contents against the Packagist
 * metadata, the channel zipball, and the qualified exact-SHA tree.
 */

use Maatify\Currency\ReleaseVerification\ReleaseArtifactRules;

require __DIR__ . '/../rav/ReleaseArtifactRules.php';

if ($argc !== 5) {
    fwrite(STDERR, "Usage: php scripts/pav/verify-published-artifact.php <root> <exact-version> <qualified-sha> <composer.phar>\n");
    exit(2);
}

$root = rtrim($argv[1], '/');
$target = $argv[2];
$qualifiedSha = $argv[3];
$composerPhar = $argv[4];

/**
 * @return array{code: int, out: string, err: string}
 */
function pavRun(array $command, ?string $cwd = null): array
{
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($command, $descriptors, $pipes, $cwd);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start process: ' . implode(' ', $command));
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    return [
        'code' => $code,
        'out' => is_string($out) ? $out : '',
        'err' => is_string($err) ? $err : '',
    ];
}

function pavRequire(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function pavRemoveTree(string $path): void
{
    if (!is_dir($path)) {
        if (is_file($path)) {
            unlink($path);
        }
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $info) {
        if (!$info instanceof SplFileInfo) {
            continue;
        }
        if ($info->isDir() && !$info->isLink()) {
            rmdir($info->getPathname());
        } else {
            unlink($info->getPathname());
        }
    }
    rmdir($path);
}

/**
 * @return array<string, string>
 */
function pavTree(string $root, string $sha): array
{
    $result = pavRun(['git', 'ls-tree', '-r', '-z', $sha], $root);
    pavRequire($result['code'] === 0, 'git ls-tree failed: ' . $result['err']);
    $tree = [];
    foreach (explode("\0", $result['out']) as $entry) {
        if ($entry === '') {
            continue;
        }
        $parts = explode("\t", $entry, 2);
        pavRequire(count($parts) === 2, 'Unexpected git tree entry');
        $meta = explode(' ', $parts[0]);
        pavRequire(count($meta) === 3 && $meta[1] === 'blob', 'Unexpected git tree metadata');
        $tree[$parts[1]] = $meta[2];
    }

    return $tree;
}

/**
 * @param array<string, string> $expected
 * @param array<string, string> $tree
 */
function pavVerifyFiles(string $directory, array $expected, array $tree, string $label): int
{
    $files = ReleaseArtifactRules::listFiles($directory);
    $expectedPaths = array_keys($expected);
    sort($expectedPaths);
    pavRequire($files === $expectedPaths, $label . ' file set mismatch against channel dist archive');
    foreach ($files as $path) {
        $reason = ReleaseArtifactRules::prohibitedReason($path);
        pavRequire($reason === null, $label . ' contains prohibited file: ' . $path . ' (' . (string) $reason . ')');
        $content = file_get_contents($directory . '/' . $path);
        pavRequire(is_string($content), $label . ' file is unreadable: ' . $path);
        $blob = sha1('blob ' . strlen($content) . "\0" . $content);
        pavRequire(isset($tree[$path]) && $tree[$path] === $blob, $label . ' file differs from qualified SHA blob: ' . $path);
        pavRequire($expected[$path] === $blob, $label . ' file differs from channel dist archive: ' . $path);
    }
    foreach (ReleaseArtifactRules::REQUIRED_FILES as $path) {
        pavRequire(in_array($path, $files, true), $label . ' is missing required file: ' . $path);
    }
    if (isset($tree['DEPRECATIONS.md'])) {
        pavRequire(in_array('DEPRECATIONS.md', $files, true), $label . ' is missing DEPRECATIONS.md');
    }

    return count($files);
}

$tempDir = sys_get_temp_dir() . '/maatify-currency-pav-' . bin2hex(random_bytes(8));

try {
    pavRequire(is_dir($root), 'Repository root is missing');
    $semver = '/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?\z/';
    pavRequire(preg_match($semver, $target) === 1, 'Target is not an exact SemVer version');
    pavRequire(preg_match('/\A[0-9a-f]{40}\z/', $qualifiedSha) === 1, 'Qualified SHA must be full lowercase 40-hex');
    $head = pavRun(['git', 'rev-parse', '--verify', $qualifiedSha . '^{commit}'], $root);
    pavRequire($head['code'] === 0 && trim($head['out']) === $qualifiedSha, 'Qualified SHA does not resolve in repository');

    $metadataRun = pavRun(['curl', '-fsSL', 'https://repo.packagist.org/p2/maatify/php-currency.json']);
    pavRequire($metadataRun['code'] === 0, 'Unable to read Packagist metadata: ' . $metadataRun['err']);
    $metadata = json_decode($metadataRun['out'], true, 512, JSON_THROW_ON_ERROR);
    pavRequire(is_array($metadata), 'Packagist metadata is not valid JSON');
    $entry = null;
    foreach (($metadata['packages']['maatify/php-currency'] ?? []) as $candidate) {
        if (is_array($candidate) && in_array($candidate['version'] ?? null, [$target, 'v' . $target], true)) {
            $entry = $candidate;
            break;
        }
    }
    pavRequire(is_array($entry), 'Exact version is not present on Packagist: ' . $target);
    $distUrl = $entry['dist']['url'] ?? null;
    $distRef = $entry['dist']['reference'] ?? null;
    $sourceRef = $entry['source']['reference'] ?? null;
    pavRequire(($entry['dist']['type'] ?? null) === 'zip' && is_string($distUrl) && $distUrl !== '', 'Packagist metadata does not expose the required dist zip artifact');
    pavRequire($distRef === $qualifiedSha && $sourceRef === $qualifiedSha, 'Packagist dist/source reference does not match qualified SHA');

    mkdir($tempDir . '/dist', 0777, true);
    mkdir($tempDir . '/root', 0777, true);
    mkdir($tempDir . '/home', 0777, true);
    mkdir($tempDir . '/cache', 0777, true);
    $zip = $tempDir . '/dist/version.zip';
    $download = pavRun(['curl', '-fsSL', $distUrl, '-o', $zip]);
    pavRequire($download['code'] === 0, 'Unable to download channel dist artifact: ' . $download['err']);
    $unzip = pavRun(['unzip', '-q', $zip, '-d', $tempDir . '/dist/unpacked']);
    pavRequire($unzip['code'] === 0, 'Unable to unpack channel dist artifact: ' . $unzip['err']);
    $topLevel = glob($tempDir . '/dist/unpacked/*', GLOB_ONLYDIR);
    pavRequire(is_array($topLevel) && count($topLevel) === 1, 'Channel dist archive must have one top-level directory');
    $distRoot = $topLevel[0];

    $tree = pavTree($root, $qualifiedSha);
    $distExpected = [];
    foreach (ReleaseArtifactRules::listFiles($distRoot) as $path) {
        $content = file_get_contents($distRoot . '/' . $path);
        pavRequire(is_string($content), 'Channel dist file is unreadable: ' . $path);
        $distExpected[$path] = sha1('blob ' . strlen($content) . "\0" . $content);
    }

    $manifest = [
        'name' => 'maatify/pav-consumer',
        'description' => 'Isolated Published Artifact Verification root',
        'type' => 'project',
        'require' => new stdClass(),
    ];
    file_put_contents($tempDir . '/root/composer.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");

    foreach (['COMPOSER_NO_BLOCKING', 'COMPOSER_NO_AUDIT', 'COMPOSER_DISABLE_NETWORK', 'COMPOSER_MIRROR_PATH_REPOS', 'COMPOSER_REPOSITORIES', 'COMPOSER'] as $name) {
        putenv($name);
    }
    putenv('COMPOSER_HOME=' . $tempDir . '/home');
    putenv('COMPOSER_CACHE_DIR=' . $tempDir . '/cache');
    putenv('COMPOSER_NO_INTERACTION=1');
    $composerVersion = pavRun([PHP_BINARY, $composerPhar, '--version'], $tempDir . '/root');
    pavRequire($composerVersion['code'] === 0, 'Unable to execute pinned Composer');
    $install = pavRun(
        [
            PHP_BINARY,
            $composerPhar,
            'require',
            'maatify/php-currency:' . $target,
            '--prefer-dist',
            '--no-interaction',
            '--no-progress',
            '--no-scripts',
            '--no-plugins',
            '--no-audit',
        ],
        $tempDir . '/root',
    );
    pavRequire($install['code'] === 0, 'Composer require failed: ' . trim($install['err'] . ' ' . $install['out']));

    $installedJson = $tempDir . '/root/vendor/composer/installed.json';
    $installedRaw = file_get_contents($installedJson);
    pavRequire(is_string($installedRaw), 'Composer installed metadata is missing');
    $installed = json_decode($installedRaw, true, 512, JSON_THROW_ON_ERROR);
    pavRequire(is_array($installed), 'Composer installed metadata is invalid');
    $package = null;
    foreach (($installed['packages'] ?? []) as $candidate) {
        if (is_array($candidate) && ($candidate['name'] ?? null) === 'maatify/php-currency') {
            $package = $candidate;
            break;
        }
    }
    pavRequire(is_array($package), 'Installed package metadata missing maatify/php-currency');
    $installedVersion = $package['version'] ?? null;
    pavRequire(in_array($installedVersion, [$target, 'v' . $target], true), 'Installed version does not equal exact target');
    pavRequire(($package['installation-source'] ?? null) === 'dist', 'Observed installation mode is not dist');
    pavRequire(($package['dist']['reference'] ?? null) === $qualifiedSha, 'Installed dist reference does not match qualified SHA');
    pavRequire(($package['dist']['url'] ?? null) === $distUrl, 'Installed dist URL does not match Packagist dist URL');

    $packagePath = $tempDir . '/root/vendor/maatify/php-currency';
    pavRequire(is_dir($packagePath), 'Installed package directory is missing');
    $fileCount = pavVerifyFiles($packagePath, $distExpected, $tree, 'installed package');
    ReleaseArtifactRules::validateArchiveLinks($packagePath);

    $readme = file_get_contents($packagePath . '/README.md');
    $security = file_get_contents($packagePath . '/SECURITY.md');
    $changelog = file_get_contents($packagePath . '/CHANGELOG.md');
    pavRequire(is_string($readme) && is_string($security) && is_string($changelog), 'Installed release-facing documents are unreadable');
    pavRequire(str_contains($readme, 'composer require maatify/php-currency:' . $target), 'Installed README does not present the exact target install command');
    pavRequire(str_contains($security, '- Release Target: `' . $target . '`'), 'Installed SECURITY does not identify the exact artifact target');
    pavRequire(str_contains($changelog, '## [' . $target . ']'), 'Installed CHANGELOG does not contain the exact target section');

    echo "PAV-TARGET: PASS - {$target}\n";
    echo "PAV-SHA: PASS - {$qualifiedSha}\n";
    echo "PAV-MANIFEST: PASS - maatify/php-currency exact version and Packagist metadata match\n";
    echo "PAV-DIST: PASS - mode=dist; url={$distUrl}; reference={$distRef}\n";
    echo "PAV-FILES: PASS - {$fileCount} files; required present; prohibited absent; links resolved; matches channel zipball and qualified tree\n";
    echo "PAV-RESULT: PASS - Published Artifact Verification for maatify/php-currency {$target} at {$qualifiedSha}\n";
    $exit = 0;
} catch (Throwable $failure) {
    echo "PAV-RESULT: FAIL - " . $failure->getMessage() . "\n";
    $exit = 1;
} finally {
    pavRemoveTree($tempDir);
}

exit($exit ?? 1);
