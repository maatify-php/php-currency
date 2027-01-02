<?php

declare(strict_types=1);

/**
 * Mechanical Release Artifact Verification (RAV) for an exact target and
 * candidate SHA (CI Workflow Standard §2.5; Library Presentation §20.2).
 *
 * Required A components are verified deterministically here. The B components
 * remain subject to the Lead's semantic acceptance recorded in the retained
 * qualification work record.
 */

if ($argc !== 5) {
    fwrite(STDERR, "Usage: php scripts/rav/verify-release-artifact.php <root> <target> <sha> <composer.phar>\n");
    exit(2);
}

$root = rtrim($argv[1], '/');
$target = $argv[2];
$sha = $argv[3];
$composerPhar = $argv[4];

/**
 * @return array{code: int, out: string, err: string}
 */
function runProcess(array $command, ?string $cwd = null): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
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

function requireTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function readText(string $root, string $path): string
{
    $file = $root . '/' . $path;
    $content = is_file($file) ? file_get_contents($file) : false;
    if (!is_string($content)) {
        throw new RuntimeException('Required file is missing or unreadable: ' . $path);
    }

    return $content;
}

/**
 * @return list<string>
 */
function listFiles(string $directory): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $info) {
        if (!$info instanceof SplFileInfo) {
            continue;
        }
        if ($info->isLink()) {
            throw new RuntimeException('Archive must not contain symbolic links: ' . $info->getPathname());
        }
        if ($info->isFile()) {
            $path = str_replace('\\', '/', substr($info->getPathname(), strlen($directory) + 1));
            $files[] = $path;
        }
    }
    sort($files);

    return $files;
}

function removeTree(string $path): void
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
 * @return array<string, string> path => git blob sha
 */
function gitTree(string $root, string $sha): array
{
    $result = runProcess(['git', 'ls-tree', '-r', '-z', $sha], $root);
    requireTrue($result['code'] === 0, 'git ls-tree failed: ' . $result['err']);
    $tree = [];
    foreach (explode("\0", $result['out']) as $entry) {
        if ($entry === '') {
            continue;
        }
        $parts = explode("\t", $entry, 2);
        requireTrue(count($parts) === 2, 'Unexpected git ls-tree entry: ' . $entry);
        $metadata = explode(' ', $parts[0]);
        requireTrue(count($metadata) === 3 && $metadata[1] === 'blob', 'Unexpected git tree metadata: ' . $parts[0]);
        $tree[$parts[1]] = $metadata[2];
    }

    return $tree;
}

/**
 * @param array<string, string> $tree
 */
function verifyArchiveContents(string $archiveDir, array $tree, string $archiveLabel): void
{
    $archiveFiles = listFiles($archiveDir);
    $prohibitedExact = [
        'AGENTS.md',
        '.gitignore',
        '.php-cs-fixer.php',
        'phpstan.neon',
        'phpunit.xml',
        '.gitattributes',
        'composer.lock',
    ];
    $prohibitedPrefixes = [
        '.agents/',
        '.claude/',
        'docs/php-engineering-standards/',
        '.github/',
        'vendor/',
        '.phpunit.cache/',
        'tmp/',
    ];

    foreach ($archiveFiles as $path) {
        requireTrue(isset($tree[$path]), $archiveLabel . ' contains a file not present in the exact SHA: ' . $path);
        $content = file_get_contents($archiveDir . '/' . $path);
        requireTrue(is_string($content), $archiveLabel . ' file is unreadable: ' . $path);
        $blob = sha1('blob ' . strlen($content) . "\0" . $content);
        requireTrue($blob === $tree[$path], $archiveLabel . ' file differs from tracked blob: ' . $path);

        requireTrue(!in_array($path, $prohibitedExact, true), $archiveLabel . ' contains prohibited file: ' . $path);
        foreach ($prohibitedPrefixes as $prefix) {
            requireTrue(!str_starts_with($path, $prefix), $archiveLabel . ' contains prohibited path: ' . $path);
        }
        $basename = basename($path);
        requireTrue($basename !== '.DS_Store', $archiveLabel . ' contains IDE metadata: ' . $path);
        requireTrue($basename !== '.phpunit.result.cache', $archiveLabel . ' contains local test artifacts: ' . $path);
        requireTrue($basename !== '.env' && !str_starts_with($basename, '.env.'), $archiveLabel . ' contains environment file: ' . $path);
        requireTrue(!str_ends_with($basename, '.pem') && !str_ends_with($basename, '.key'), $archiveLabel . ' contains secret-like file: ' . $path);
    }

    $required = [
        'README.md',
        'CURRENCY_PACKAGE_REFERENCE.md',
        'CHANGELOG.md',
        'SECURITY.md',
        'CONTRIBUTING.md',
        'CODE_OF_CONDUCT.md',
        'LICENSE',
        'composer.json',
        'docs/guides/USAGE_GUIDE.md',
        'docs/CI_VERIFICATION.md',
        'docs/decisions/DECISIONS_INDEX.md',
        'llms.txt',
        'schema/currency.sql',
        'schema/README.md',
    ];
    foreach ($required as $path) {
        requireTrue(in_array($path, $archiveFiles, true), $archiveLabel . ' is missing required file: ' . $path);
    }
    foreach (array_keys($tree) as $path) {
        if (str_starts_with($path, 'src/') && str_ends_with($path, '.php')) {
            requireTrue(in_array($path, $archiveFiles, true), $archiveLabel . ' is missing runtime source: ' . $path);
        }
        if (str_starts_with($path, 'examples/') && str_ends_with($path, '.php')) {
            requireTrue(in_array($path, $archiveFiles, true), $archiveLabel . ' is missing example: ' . $path);
        }
    }
    requireTrue(isset($tree['DEPRECATIONS.md']) || !in_array('DEPRECATIONS.md', $archiveFiles, true), 'Unexpected DEPRECATIONS.md');
    if (isset($tree['DEPRECATIONS.md'])) {
        requireTrue(in_array('DEPRECATIONS.md', $archiveFiles, true), $archiveLabel . ' is missing DEPRECATIONS.md');
    }

    foreach ($archiveFiles as $path) {
        if (!str_ends_with($path, '.md')) {
            continue;
        }
        $markdown = file_get_contents($archiveDir . '/' . $path);
        requireTrue(is_string($markdown), $archiveLabel . ' markdown is unreadable: ' . $path);
        preg_match_all('/!?\[[^\]]*\]\(([^)]+)\)/', $markdown, $matches);
        foreach ($matches[1] as $rawLink) {
            $rawLink = trim($rawLink, " \t\n\r\0\x0B<>");
            if ($rawLink === '' || str_starts_with($rawLink, '#')
                || str_starts_with($rawLink, 'http://') || str_starts_with($rawLink, 'https://')
                || str_starts_with($rawLink, 'mailto:')) {
                continue;
            }
            $targetPath = rawurldecode(explode('#', $rawLink, 2)[0]);
            if ($targetPath === '') {
                continue;
            }
            $resolved = $archiveDir . '/' . dirname($path);
            if (dirname($path) === '.') {
                $resolved = $archiveDir;
            }
            $candidate = realpath($resolved . '/' . $targetPath);
            requireTrue(
                $candidate !== false && str_starts_with($candidate, realpath($archiveDir) . DIRECTORY_SEPARATOR),
                $archiveLabel . ' has escaping link in ' . $path . ': ' . $rawLink,
            );
            requireTrue(
                $candidate !== false && file_exists($candidate),
                $archiveLabel . ' has broken relative link in ' . $path . ': ' . $rawLink,
            );
        }
    }
}

$results = [];
$runCheck = static function (string $id, callable $check) use (&$results): void {
    try {
        $detail = $check();
        $results[] = ['id' => $id, 'status' => 'PASS', 'detail' => is_string($detail) ? $detail : ''];
    } catch (Throwable $failure) {
        $results[] = ['id' => $id, 'status' => 'FAIL', 'detail' => $failure->getMessage()];
    }
};

$tempDir = sys_get_temp_dir() . '/maatify-currency-rav-' . bin2hex(random_bytes(8));
$archiveError = null;
$archiveData = null;

try {
    requireTrue(is_dir($root), 'Repository root is missing: ' . $root);
    $semverPattern = '/\A(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)\.(?:0|[1-9][0-9]*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?\z/';
    requireTrue(preg_match($semverPattern, $target) === 1, 'Target is not an exact SemVer version: ' . $target);
    requireTrue(preg_match('/\A[0-9a-f]{40}\z/', $sha) === 1, 'Candidate SHA must be a full lowercase 40-hex SHA: ' . $sha);

    $head = runProcess(['git', 'rev-parse', 'HEAD'], $root);
    requireTrue($head['code'] === 0, 'git rev-parse HEAD failed: ' . $head['err']);
    requireTrue(trim($head['out']) === $sha, 'Checked-out HEAD does not equal candidate SHA');
    $resolved = runProcess(['git', 'rev-parse', '--verify', $sha . '^{commit}'], $root);
    requireTrue($resolved['code'] === 0 && trim($resolved['out']) === $sha, 'Candidate SHA does not resolve to the exact commit');
    $status = runProcess(['git', 'status', '--porcelain', '--untracked-files=all'], $root);
    requireTrue($status['code'] === 0, 'git status failed: ' . $status['err']);
    requireTrue(trim($status['out']) === '', 'Working tree must be clean for exact-SHA verification');

    $runCheck('RP-MANIFEST', static function () use ($root, $composerPhar): string {
        $raw = readText($root, 'composer.json');
        $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        requireTrue(is_array($manifest), 'composer.json must decode to an object');
        requireTrue(($manifest['name'] ?? null) === 'maatify/php-currency', 'Unexpected Composer package name');
        requireTrue(!array_key_exists('version', $manifest), 'composer.json must not contain a version field');
        requireTrue(($manifest['type'] ?? null) === 'library', 'composer.json type must be library');
        requireTrue(($manifest['license'] ?? null) === 'proprietary', 'composer.json license must match LICENSE');
        requireTrue(($manifest['autoload']['psr-4']['Maatify\\Currency\\'] ?? null) === 'src/', 'Production PSR-4 autoload mapping is missing');
        requireTrue(!array_key_exists('repositories', $manifest), 'composer.json must not declare repositories');
        $validation = runProcess([PHP_BINARY, $composerPhar, 'validate', '--strict'], $root);
        requireTrue($validation['code'] === 0, 'composer validate --strict failed: ' . trim($validation['err'] . ' ' . $validation['out']));

        return 'package identity and manifest valid';
    });

    $runCheck('RP-CL-STRUCT', static function () use ($root, $target): string {
        $changelog = readText($root, 'CHANGELOG.md');
        $lines = preg_split('/\R/', $changelog);
        requireTrue(is_array($lines), 'CHANGELOG.md could not be split into lines');
        $targetHeading = '## [' . $target . ']';
        $targetMatches = [];
        $headings = [];
        foreach ($lines as $index => $line) {
            if (str_starts_with($line, '## [')) {
                $headings[] = ['index' => $index, 'line' => $line];
            }
            if ($line === $targetHeading) {
                $targetMatches[] = $index;
            }
        }
        requireTrue(count($targetMatches) === 1, 'CHANGELOG.md must contain exactly one undated exact target heading: ' . $targetHeading);
        requireTrue(!str_contains($changelog, $targetHeading . ' - '), 'Unpublished target section must not carry a release date');
        requireTrue($headings !== [] && $headings[0]['line'] === '## [Unreleased]', 'CHANGELOG.md must start with an empty [Unreleased] section when prepared');
        $unreleased = $headings[0];
        $targetHeadingIndex = array_search($targetHeading, array_column($headings, 'line'), true);
        requireTrue(is_int($targetHeadingIndex) && $targetHeadingIndex === 1, 'Exact target section must directly follow [Unreleased]');
        $targetIndex = $headings[$targetHeadingIndex]['index'];
        $nextHeadingIndex = $headings[2]['index'] ?? count($lines);
        $targetBody = trim(implode("\n", array_slice($lines, $targetIndex + 1, $nextHeadingIndex - $targetIndex - 1)));
        requireTrue($targetBody !== '', 'Exact target section must contain the allocated changes');
        $nextIndex = $headings[1]['index'];
        $unreleasedBody = trim(implode("\n", array_slice($lines, $unreleased['index'] + 1, $nextIndex - $unreleased['index'] - 1)));
        requireTrue($unreleasedBody === '', 'Unallocated changes must not remain under [Unreleased] for exact target preparation');
        requireTrue(preg_match('/^\[Unreleased\]:\s+/m', $changelog) !== 1, 'CHANGELOG.md must not invent an [Unreleased] compare link without a published base');
        requireTrue(preg_match('/^\[' . preg_quote($target, '/') . '\]:\s+/m', $changelog) !== 1, 'CHANGELOG.md must not link an unpublished target to a Release');

        return 'exact undated target section present; [Unreleased] boundary clean';
    });

    $runCheck('RP-ID-TARGET', static function () use ($root, $target): string {
        $readme = readText($root, 'README.md');
        requireTrue(str_contains($readme, '- Release Target: `' . $target . '`'), 'README must identify the exact release target');
        requireTrue(str_contains($readme, '- Artifact lifecycle: Release Candidate (prepared)'), 'README must identify the artifact lifecycle as prepared Release Candidate');
        requireTrue(str_contains($readme, '- Publication State at qualification: unpublished'), 'README must state the publication state at qualification');
        requireTrue(str_contains($readme, '- Stable Support: none'), 'README must state that the prepared target establishes no Stable support');

        return 'README exact target and unpublished preparation state present; B semantic review remains required';
    });

    $runCheck('RP-INSTALL', static function () use ($root, $target): string {
        $readme = readText($root, 'README.md');
        $install = 'composer require maatify/php-currency:' . $target;
        requireTrue(str_contains($readme, $install), 'README must show the exact target installation command: ' . $install);
        requireTrue(str_contains($readme, 'resolves only after publication'), 'README must explain that the exact target resolves only after publication');

        return 'exact install target and post-publication explanation present; B semantic review remains required';
    });

    $runCheck('RP-SEC-LIFECYCLE', static function () use ($root, $target): string {
        $security = readText($root, 'SECURITY.md');
        requireTrue(str_contains($security, '- Release Target: `' . $target . '`'), 'SECURITY.md must identify the exact release target');
        requireTrue(str_contains($security, '- Publication State at qualification: unpublished'), 'SECURITY.md must state the publication state at qualification');
        requireTrue(str_contains($security, '- Stable Support: none'), 'SECURITY.md must state that no Stable support line exists');
        requireTrue(str_contains($security, 'no supported Stable release line'), 'SECURITY.md must retain the actual unpublished support state');

        return 'SECURITY artifact lifecycle and unpublished support state present; B semantic review remains required';
    });

    $runCheck('RP-FALSE-PUB-GUARD', static function () use ($root, $target): string {
        $readme = readText($root, 'README.md');
        $security = readText($root, 'SECURITY.md');
        requireTrue(str_contains($readme, 'Status-Development-blue'), 'README must retain the actual Development publication badge before publication');
        requireTrue(!str_contains($readme, 'Status-Stable-'), 'README must not claim a Stable badge before publication');
        requireTrue(!str_contains($readme, 'Status-Release_Candidate-'), 'README must not claim a published RC badge before publication');
        requireTrue(!str_contains($readme, 'Latest Version'), 'README must not present the prepared target as latest before publication');
        requireTrue(!str_contains($security, 'The actively supported release line is'), 'SECURITY.md must not present a supported Stable line before publication');
        requireTrue(!str_contains($security, '| `' . $target . '` | Yes |'), 'SECURITY.md must not mark the prepared target as supported');

        return 'supporting guard: no false publication or support claim detected';
    });

    $tree = gitTree($root, $sha);

    $runCheck('RP-FILES', static function () use ($root, $sha, $tempDir, $tree, $composerPhar, &$archiveData): string {
        mkdir($tempDir . '/git', 0777, true);
        mkdir($tempDir . '/composer', 0777, true);
        $gitTar = $tempDir . '/git-archive.tar';
        $gitResult = runProcess(['git', 'archive', '--format=tar', '-o', $gitTar, $sha], $root);
        requireTrue($gitResult['code'] === 0, 'git archive failed: ' . $gitResult['err']);
        $extractGit = runProcess(['tar', '-xf', $gitTar, '-C', $tempDir . '/git']);
        requireTrue($extractGit['code'] === 0, 'git archive extraction failed: ' . $extractGit['err']);

        $composerResult = runProcess(
            [PHP_BINARY, $composerPhar, 'archive', '--format=tar', '--dir=' . $tempDir . '/composer', '--file=composer-archive'],
            $root,
        );
        requireTrue($composerResult['code'] === 0, 'composer archive failed: ' . trim($composerResult['err'] . ' ' . $composerResult['out']));
        $composerTar = $tempDir . '/composer/composer-archive.tar';
        requireTrue(is_file($composerTar), 'composer archive output is missing: ' . $composerTar);
        mkdir($tempDir . '/composer-files', 0777, true);
        $extractComposer = runProcess(['tar', '-xf', $composerTar, '-C', $tempDir . '/composer-files']);
        requireTrue($extractComposer['code'] === 0, 'composer archive extraction failed: ' . $extractComposer['err']);

        verifyArchiveContents($tempDir . '/git', $tree, 'git archive');
        verifyArchiveContents($tempDir . '/composer-files', $tree, 'composer archive');
        $gitFiles = listFiles($tempDir . '/git');
        $composerFiles = listFiles($tempDir . '/composer-files');
        requireTrue($gitFiles === $composerFiles, 'git archive and composer archive file sets differ');
        $archiveData = [
            'git_archive_sha256' => hash_file('sha256', $gitTar),
            'composer_archive_sha256' => hash_file('sha256', $composerTar),
            'file_count' => count($gitFiles),
            'git_archive' => $gitTar,
            'composer_archive' => $composerTar,
            'git_dir' => $tempDir . '/git',
            'composer_dir' => $tempDir . '/composer-files',
        ];

        return 'both archives checked: ' . count($gitFiles) . ' files, required present, prohibited absent, links resolved';
    });

    $runCheck('RP-DIST', static function () use (&$archiveData): string {
        requireTrue(is_array($archiveData), 'Archive evidence unavailable');
        return 'git archive sha256=' . $archiveData['git_archive_sha256']
            . '; composer archive sha256=' . $archiveData['composer_archive_sha256']
            . '; both archives byte-correspond to the exact SHA tree';
    });
} catch (Throwable $failure) {
    $archiveError = $failure->getMessage();
} finally {
    if ($archiveError !== null) {
        $results[] = ['id' => 'RELEASE-ARTIFACT-VERIFICATION', 'status' => 'FAIL', 'detail' => $archiveError];
    }
}

$hasFailure = false;
foreach ($results as $result) {
    if ($result['status'] === 'FAIL') {
        $hasFailure = true;
    }
    echo $result['id'] . ': ' . $result['status'] . ($result['detail'] !== '' ? ' - ' . $result['detail'] : '') . "\n";
}
echo "RP-NO-FALSE-PUB: B semantic acceptance required by Lead (supporting guard recorded above)\n";
echo "RP-TIME-SCOPE: B semantic acceptance required by Lead\n";
echo "RP-CL-SEMANTIC: B semantic acceptance required by Lead\n";

removeTree($tempDir);

if ($hasFailure) {
    echo "FAIL: Release Artifact Verification mechanical checks failed for target {$target} at {$sha}\n";
    exit(1);
}
if (!is_array($archiveData)) {
    echo "FAIL: Release Artifact Verification did not complete archive verification for target {$target} at {$sha}\n";
    exit(1);
}
echo "PASS: Release Artifact Verification mechanical checks passed for target {$target} at {$sha}\n";
echo "Lead semantic acceptance for B components remains required and must be recorded in the retained qualification work record.\n";
exit(0);
