<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Release;

use FilesystemIterator;
use Maatify\Currency\ReleaseVerification\ReleaseArtifactRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

require_once dirname(__DIR__, 3) . '/scripts/rav/ReleaseArtifactRules.php';

#[CoversClass(ReleaseArtifactRules::class)]
/**
 * Unit coverage for Release Artifact Verification archive and retained-document rules.
 */
final class ReleaseArtifactRulesTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function prohibitedPaths(): iterable
    {
        yield 'JetBrains workspace' => ['.idea/workspace.xml'];
        yield 'JetBrains project root' => ['.idea/misc.xml'];
        yield 'VS Code settings' => ['.vscode/settings.json'];
        yield 'IntelliJ module file' => ['currency.iml'];
        yield 'Eclipse settings directory' => ['.settings/org.eclipse.core.resources.prefs'];
        yield 'NetBeans project directory' => ['nbproject/project.xml'];
        yield 'Eclipse project file' => ['.project'];
        yield 'macOS Finder metadata' => ['.DS_Store'];
        yield 'Windows thumbnail cache' => ['Thumbs.db'];
        yield 'Node workspace file' => ['currency.code-workspace'];
        yield 'Editor swap file' => ['src/CurrencyDTO.php.swp'];
        yield 'Editor backup file' => ['README.md~'];
        yield 'Local log artifact' => ['tests/phpunit.log'];
        yield 'Environment file' => ['.env.local'];
        yield 'Vendor directory' => ['vendor/autoload.php'];
        yield 'Composer lock' => ['composer.lock'];
        yield 'Repository governance' => ['AGENTS.md'];
        yield 'Pinned standards directory' => ['docs/php-engineering-standards/STANDARDS_MANIFEST.md'];
        yield 'CI workflow directory' => ['.github/workflows/ci.yml'];
        yield 'PEM certificate or key material' => ['certs/server.pem'];
        yield 'Private key file' => ['certs/private.key'];
    }

    #[Test]
    #[DataProvider('prohibitedPaths')]
    public function prohibitedReason_rejects_ide_local_and_distribution_assets(string $path): void
    {
        $reason = ReleaseArtifactRules::prohibitedReason($path);

        self::assertNotNull($reason);
        self::assertNotSame('', $reason);
    }

    /** @return iterable<string, array{string}> */
    public static function allowedPaths(): iterable
    {
        yield 'root readme' => ['README.md'];
        yield 'runtime class' => ['src/DTO/CurrencyDTO.php'];
        yield 'usage guide' => ['docs/guides/USAGE_GUIDE.md'];
        yield 'schema asset' => ['schema/currency.sql'];
        yield 'example' => ['examples/01-create-currency-and-content.php'];
        yield 'test' => ['tests/Unit/Release/ReleaseArtifactRulesTest.php'];
    }

    #[Test]
    #[DataProvider('allowedPaths')]
    public function prohibitedReason_accepts_required_consumer_and_runtime_files(string $path): void
    {
        self::assertNull(ReleaseArtifactRules::prohibitedReason($path));
    }

    #[Test]
    public function validateArchive_rejects_jetbrains_workspace_metadata(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $tree = $this->createRequiredArchiveFixture($directory);
            ReleaseArtifactRules::validateArchive($directory, $tree, 'fixture archive');

            $this->writeFile($directory, '.idea/workspace.xml', '<project version="4"/>');
            $tree['.idea/workspace.xml'] = $this->blobHash($directory, '.idea/workspace.xml');

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('.idea/workspace.xml');
            ReleaseArtifactRules::validateArchive($directory, $tree, 'fixture archive');
        } finally {
            self::removeTree($directory);
        }
    }

    #[Test]
    public function validateArchive_rejects_vscode_metadata(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $tree = $this->createRequiredArchiveFixture($directory);
            $this->writeFile($directory, '.vscode/settings.json', '{}');
            $tree['.vscode/settings.json'] = $this->blobHash($directory, '.vscode/settings.json');

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('.vscode/settings.json');
            ReleaseArtifactRules::validateArchive($directory, $tree, 'fixture archive');
        } finally {
            self::removeTree($directory);
        }
    }

    #[Test]
    public function validateArchiveLinks_checks_llms_txt_relative_links(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $this->writeFile($directory, 'README.md', '# Fixture');
            $this->writeFile($directory, 'llms.txt', "[Broken](missing.md)\n");

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('llms.txt');
            ReleaseArtifactRules::validateArchiveLinks($directory);
        } finally {
            self::removeTree($directory);
        }
    }

    #[Test]
    public function validateArchiveLinks_checks_reference_style_links_and_definitions(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $this->writeFile($directory, 'README.md', "# Fixture\n");
            $this->writeFile(
                $directory,
                'docs/guide.md',
                "[Missing target][missing]\n\n[missing]: ../missing.md\n",
            );

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('broken relative link in docs/guide.md: ../missing.md');
            ReleaseArtifactRules::validateArchiveLinks($directory);
        } finally {
            self::removeTree($directory);
        }
    }

    #[Test]
    public function validateArchiveLinks_rejects_undefined_reference_links(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $this->writeFile($directory, 'README.md', "# Fixture\n");
            $this->writeFile($directory, 'docs/guide.md', "[Undefined][no-such-definition]\n");

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('undefined reference link in docs/guide.md');
            ReleaseArtifactRules::validateArchiveLinks($directory);
        } finally {
            self::removeTree($directory);
        }
    }

    #[Test]
    public function validateArchiveLinks_accepts_valid_inline_and_reference_links(): void
    {
        $directory = $this->fixtureDirectory();
        try {
            $this->writeFile($directory, 'README.md', "# Fixture\n");
            $this->writeFile($directory, 'docs/guide.md', "[Guide](../README.md)\n");
            $this->writeFile(
                $directory,
                'llms.txt',
                "[README](README.md)\n[Reference][guide]\n\n[guide]: docs/guide.md\n",
            );

            ReleaseArtifactRules::validateArchiveLinks($directory);
            self::assertFileExists($directory . '/llms.txt');
        } finally {
            self::removeTree($directory);
        }
    }

    private function fixtureDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/currency-rav-rules-' . bin2hex(random_bytes(6));
        mkdir($directory, 0777, true);

        return $directory;
    }

    /**
     * @return array<string, string>
     */
    private function createRequiredArchiveFixture(string $directory): array
    {
        $tree = [];
        foreach (ReleaseArtifactRules::REQUIRED_FILES as $path) {
            $content = str_ends_with($path, '.md') ? "# Placeholder\n" : "placeholder\n";
            if ($path === 'llms.txt') {
                $content = "Placeholder\n";
            }
            $this->writeFile($directory, $path, $content);
            $tree[$path] = $this->blobHash($directory, $path);
        }

        return $tree;
    }

    private function writeFile(string $directory, string $path, string $content): void
    {
        $fullPath = $directory . '/' . $path;
        $parent = dirname($fullPath);
        if (!is_dir($parent)) {
            mkdir($parent, 0777, true);
        }
        file_put_contents($fullPath, $content);
    }

    private function blobHash(string $directory, string $path): string
    {
        $content = (string) file_get_contents($directory . '/' . $path);

        return sha1('blob ' . strlen($content) . "\0" . $content);
    }

    private static function removeTree(string $path): void
    {
        if (!is_dir($path)) {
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
}
