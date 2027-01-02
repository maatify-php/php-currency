<?php

declare(strict_types=1);

namespace Maatify\Currency\ReleaseVerification;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Deterministic archive and retained-document rules for Release Artifact
 * Verification (Composer Package Standard §26, CI Workflow Standard §2.5.2).
 */
final class ReleaseArtifactRules
{
    /** @var list<string> */
    public const REQUIRED_FILES = [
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

    /** @var list<string> */
    private const PROHIBITED_EXACT = [
        'AGENTS.md',
        '.gitignore',
        '.php-cs-fixer.php',
        'phpstan.neon',
        'phpunit.xml',
        '.gitattributes',
        'composer.lock',
    ];

    /** @var list<string> */
    private const PROHIBITED_PREFIXES = [
        '.agents/',
        '.claude/',
        'docs/php-engineering-standards/',
        '.github/',
        'vendor/',
        '.phpunit.cache/',
        'tmp/',
        'coverage/',
        'nbproject/',
    ];

    /** @var list<string> */
    private const PROHIBITED_BASENAMES = [
        '.ds_store',
        '.phpunit.result.cache',
        '.project',
        '.classpath',
        'thumbs.db',
        'desktop.ini',
    ];

    /**
     * Returns a reason when the archive path is prohibited, otherwise null.
     */
    public static function prohibitedReason(string $path): ?string
    {
        $normalized = ltrim($path, '/');
        if ($normalized === '') {
            return null;
        }

        if (in_array($normalized, self::PROHIBITED_EXACT, true)) {
            return 'repository-development governance/tooling asset';
        }

        foreach (self::PROHIBITED_PREFIXES as $prefix) {
            if (str_starts_with($normalized, $prefix)) {
                return 'prohibited development/local path';
            }
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '') {
                continue;
            }
            if (str_starts_with($segment, '.')) {
                return 'hidden development/IDE metadata segment: ' . $segment;
            }
            $lowerSegment = strtolower($segment);
            if (in_array($lowerSegment, self::PROHIBITED_BASENAMES, true)) {
                return 'IDE or local metadata file: ' . $segment;
            }
            if (str_ends_with($lowerSegment, '.iml')
                || str_ends_with($lowerSegment, '.code-workspace')
                || str_ends_with($lowerSegment, '.sublime-project')) {
                return 'IDE project metadata file: ' . $segment;
            }
            if (str_ends_with($lowerSegment, '.pem') || str_ends_with($lowerSegment, '.key')) {
                return 'secret-like file: ' . $segment;
            }
            if (str_ends_with($segment, '~')
                || preg_match('/\.(?:swp|swo|swn|bak|tmp|log)$/i', $segment) === 1) {
                return 'local task/editor artifact: ' . $segment;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function listFiles(string $directory): array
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

    /**
     * @param array<string, string> $tree path => git blob sha
     */
    public static function validateArchive(string $archiveDir, array $tree, string $archiveLabel): void
    {
        $archiveFiles = self::listFiles($archiveDir);

        foreach ($archiveFiles as $path) {
            if (!isset($tree[$path])) {
                throw new RuntimeException($archiveLabel . ' contains a file not present in the exact SHA: ' . $path);
            }
            $content = file_get_contents($archiveDir . '/' . $path);
            if (!is_string($content)) {
                throw new RuntimeException($archiveLabel . ' file is unreadable: ' . $path);
            }
            $blob = sha1('blob ' . strlen($content) . "\0" . $content);
            if ($blob !== $tree[$path]) {
                throw new RuntimeException($archiveLabel . ' file differs from tracked blob: ' . $path);
            }

            $prohibited = self::prohibitedReason($path);
            if ($prohibited !== null) {
                throw new RuntimeException($archiveLabel . ' contains prohibited file: ' . $path . ' (' . $prohibited . ')');
            }
        }

        foreach (self::REQUIRED_FILES as $path) {
            if (!in_array($path, $archiveFiles, true)) {
                throw new RuntimeException($archiveLabel . ' is missing required file: ' . $path);
            }
        }
        foreach (array_keys($tree) as $path) {
            if (str_starts_with($path, 'src/') && str_ends_with($path, '.php') && !in_array($path, $archiveFiles, true)) {
                throw new RuntimeException($archiveLabel . ' is missing runtime source: ' . $path);
            }
            if (str_starts_with($path, 'examples/') && str_ends_with($path, '.php') && !in_array($path, $archiveFiles, true)) {
                throw new RuntimeException($archiveLabel . ' is missing example: ' . $path);
            }
        }
        if (isset($tree['DEPRECATIONS.md']) && !in_array('DEPRECATIONS.md', $archiveFiles, true)) {
            throw new RuntimeException($archiveLabel . ' is missing DEPRECATIONS.md');
        }

        self::validateArchiveLinks($archiveDir);
    }

    public static function validateArchiveLinks(string $archiveDir): void
    {
        $archiveReal = realpath($archiveDir);
        if ($archiveReal === false) {
            throw new RuntimeException('Archive directory does not exist: ' . $archiveDir);
        }
        foreach (self::listFiles($archiveDir) as $path) {
            if (!str_ends_with($path, '.md') && $path !== 'llms.txt') {
                continue;
            }
            $markdown = file_get_contents($archiveDir . '/' . $path);
            if (!is_string($markdown)) {
                throw new RuntimeException('Retained document is unreadable: ' . $path);
            }
            self::validateDocumentLinks($archiveReal, $path, $markdown);
        }
    }

    public static function validateDocumentLinks(string $archiveReal, string $sourcePath, string $markdown): void
    {
        $lines = preg_split('/\R/', $markdown);
        if (!is_array($lines)) {
            throw new RuntimeException('Document could not be split into lines: ' . $sourcePath);
        }
        $definitions = [];
        $contentLines = [];
        $inFence = false;
        foreach ($lines as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $inFence = !$inFence;
                continue;
            }
            if ($inFence) {
                continue;
            }
            $contentLines[] = preg_replace('/`[^`]*`/', '', $line) ?? $line;
        }

        foreach ($contentLines as $line) {
            if (preg_match('/^\s{0,3}\[([^\]]+)\]:\s*(.+)$/', $line, $definition) === 1) {
                $id = strtolower(trim($definition[1]));
                $definitions[$id] = self::parseLinkDestination($definition[2]);
            }
        }

        foreach ($contentLines as $line) {
            if (preg_match('/^\s{0,3}\[([^\]]+)\]:\s*(.+)$/', $line, $definition) === 1) {
                self::validateRelativeTarget($archiveReal, $sourcePath, self::parseLinkDestination($definition[2]));
                continue;
            }
            preg_match_all('/!?\[[^\]]*\]\(([^)]+)\)/u', $line, $inlineMatches, PREG_SET_ORDER);
            foreach ($inlineMatches as $match) {
                self::validateRelativeTarget($archiveReal, $sourcePath, self::parseLinkDestination($match[1]));
            }
            preg_match_all('/!?\[([^\]]+)\]\[([^\]]*)\]/u', $line, $referenceMatches, PREG_SET_ORDER);
            foreach ($referenceMatches as $match) {
                $label = $match[1];
                $reference = $match[2];
                $id = strtolower(trim($reference !== '' ? $reference : $label));
                if (!isset($definitions[$id])) {
                    throw new RuntimeException(
                        'Retained document has undefined reference link in ' . $sourcePath . ': [' . $label . '][' . $reference . ']',
                    );
                }
            }
        }
    }

    private static function parseLinkDestination(string $raw): string
    {
        $destination = trim($raw);
        if (str_starts_with($destination, '<')) {
            $end = strpos($destination, '>');
            if ($end !== false) {
                return substr($destination, 1, $end - 1);
            }
        }
        $parts = preg_split('/\s+/', $destination);
        if (is_array($parts) && isset($parts[0])) {
            return $parts[0];
        }

        return $destination;
    }

    public static function validateRelativeTarget(string $archiveReal, string $sourcePath, string $rawLink): void
    {
        $rawLink = trim($rawLink, " \t\n\r\0\x0B<>");
        if ($rawLink === '' || str_starts_with($rawLink, '#')
            || preg_match('/\A[a-z][a-z0-9+.-]*:/i', $rawLink) === 1) {
            return;
        }
        $targetPath = rawurldecode(explode('#', $rawLink, 2)[0]);
        if ($targetPath === '') {
            return;
        }
        if (str_starts_with($targetPath, '/')) {
            throw new RuntimeException('Retained document uses a root-relative local link in ' . $sourcePath . ': ' . $rawLink);
        }
        $baseDir = $archiveReal . '/' . dirname($sourcePath);
        if (dirname($sourcePath) === '.') {
            $baseDir = $archiveReal;
        }
        $candidate = realpath($baseDir . '/' . $targetPath);
        if ($candidate === false
            || !str_starts_with($candidate, $archiveReal . DIRECTORY_SEPARATOR)
            || !file_exists($candidate)) {
            throw new RuntimeException('Retained document has broken relative link in ' . $sourcePath . ': ' . $rawLink);
        }
    }
}
