<?php

declare(strict_types=1);

namespace Maatify\Currency\Tests\Unit\Schema;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Schema file contract of Currency (Package Building §6), checked without a database (Unit):
 * the Package owns exactly two `maa_currency_` tables, each with `PRIMARY KEY (id)`, a COMMENT on
 * every column, the policies in the SQL header, and its SQL never touches an unprefixed table.
 * This test reads the schema file and package SQL. Real-database Integration verification is a
 * separate suite.
 */
final class SchemaFileContractTest extends TestCase
{
    private const SCHEMA = 'schema/currency.sql';
    private const TABLES = ['maa_currency_currencies', 'maa_currency_currency_contents'];

    #[Test]
    public function schema_directory_has_the_canonical_file_and_the_readme(): void
    {
        $sqlFiles = glob(self::root() . '/schema/*.sql');
        self::assertIsArray($sqlFiles);
        self::assertSame([self::root() . '/' . self::SCHEMA], $sqlFiles);
        self::assertFileExists(self::root() . '/schema/README.md');
        self::assertFileDoesNotExist(self::root() . '/schema.sql');
    }

    #[Test]
    public function package_owns_exactly_the_two_prefixed_tables(): void
    {
        $matches = [];
        preg_match_all('/^CREATE TABLE `([a-z0-9_]+)` \(/m', $this->schema(), $matches);
        self::assertSame(self::TABLES, $matches[1]);
        self::assertDoesNotMatchRegularExpression(
            '/\b(DROP|ALTER|RENAME)\s+TABLE\b/i',
            self::withoutComments($this->schema()),
        );
    }

    #[Test]
    public function every_table_has_primary_key_id(): void
    {
        foreach ($this->tableBodies() as $table => $body) {
            self::assertStringContainsString('PRIMARY KEY (`id`)', $body, $table . ' needs PRIMARY KEY (id)');
            self::assertMatchesRegularExpression('/^    `id`\s+INT UNSIGNED\s+NOT NULL AUTO_INCREMENT$/m', $body, $table . ' id column');
        }
    }

    #[Test]
    public function every_column_has_a_comment_and_every_key_is_prefixed(): void
    {
        foreach ($this->tableBodies() as $table => $body) {
            $columns = 0;
            $definitions = preg_split('/\n(?=    `?\w)/', $body);
            self::assertIsArray($definitions);
            foreach ($definitions as $definition) {
                $definition = trim($definition);
                if ($definition === '') {
                    continue;
                }
                if (preg_match('/^(PRIMARY KEY|UNIQUE KEY|KEY|CONSTRAINT) /', $definition) === 1) {
                    if (preg_match('/^(UNIQUE KEY|KEY|CONSTRAINT) `?(\w+)`?/', $definition, $name) === 1) {
                        $stripped = preg_replace('/^(uq|idx|fk|chk)_/', '', $name[2]) ?? '';
                        self::assertStringStartsWith('maa_currency_', $stripped, $table . ': ' . $name[2]);
                    }
                    continue;
                }
                if (str_starts_with($definition, '`')) {
                    $columns++;
                    self::assertMatchesRegularExpression("/\\bCOMMENT '[^']{8,}'/", $definition, $table . ': a column without a meaningful COMMENT: ' . $definition);
                }
            }
            self::assertGreaterThanOrEqual(6, $columns, $table);
        }
    }

    #[Test]
    public function header_documents_every_policy(): void
    {
        $schema = $this->schema();
        $header = substr($schema, 0, (int) strpos($schema, 'CREATE TABLE'));

        foreach (['Primary key:', 'Soft delete:', 'Display order:', 'Uniqueness:', 'Foreign keys:', 'No FK and no JOIN to a Host table', 'Charset/collation:', 'Install:'] as $policy) {
            self::assertStringContainsString($policy, $header, 'the SQL header must document: ' . $policy);
        }
    }

    #[Test]
    public function schema_references_only_owned_tables(): void
    {
        $matches = [];
        preg_match_all('/REFERENCES\s+`([a-z0-9_]+)`/', $this->schema(), $matches);

        self::assertNotSame([], $matches[1]);
        foreach ($matches[1] as $referenced) {
            self::assertContains($referenced, self::TABLES, 'FK to a table outside the Package: ' . $referenced);
        }
        self::assertSame(['maa_currency_currencies'], $matches[1]);
    }

    #[Test]
    public function contents_use_nullable_language_code_identity_without_language_id(): void
    {
        $contents = $this->tableBodies()['maa_currency_currency_contents'];

        self::assertStringContainsString('`language_code`          VARCHAR(16)  NULL', $contents);
        self::assertStringContainsString('`language_code_identity` VARCHAR(64)', $contents);
        self::assertStringContainsString('UNIQUE KEY `uq_maa_currency_currency_contents_identity` (`currency_id`, `language_code_identity`)', $contents);
        self::assertStringContainsString('`language_code` IS NULL', $contents);
        self::assertStringNotContainsString('language_id', $this->schema());
        self::assertStringNotContainsString('maa_currency_currency_translations', $this->schema());
        self::assertStringNotContainsString('maa_language_core', $this->schema());
        self::assertStringNotContainsString('php-language-core', $this->schema());
    }

    #[Test]
    public function package_has_no_language_core_dependency(): void
    {
        $composer = json_decode((string) file_get_contents(self::root() . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($composer);
        $require = $composer['require'] ?? [];
        self::assertIsArray($require);
        self::assertArrayNotHasKey('maatify/php-language-core', $require);

        $scanned = 0;
        foreach (self::files(self::root() . '/src', ['php']) as $file) {
            $scanned++;
            $source = (string) file_get_contents($file);
            self::assertStringNotContainsString('Maatify\\LanguageCore', $source, $file . ' references LanguageCore');
        }
        self::assertGreaterThan(10, $scanned);
    }

    #[Test]
    public function package_sql_touches_only_prefixed_tables(): void
    {
        $scanned = 0;
        foreach (self::files(self::root() . '/src', ['php']) as $file) {
            $scanned++;
            foreach (self::referencedTables(self::withoutComments((string) file_get_contents($file))) as $table) {
                self::assertStringStartsWith('maa_currency_', $table, $file . ' touches a table outside the Package namespace');
            }
        }
        self::assertGreaterThan(10, $scanned);
    }

    #[Test]
    public function repositories_name_the_prefixed_package_tables(): void
    {
        $source = (string) file_get_contents(self::root() . '/src/Repository/Pdo/PdoCurrencyCommandRepository.php');

        self::assertStringContainsString("private const CURRENCY_TABLE = 'maa_currency_currencies';", $source);
        self::assertStringContainsString("private const CONTENT_TABLE = 'maa_currency_currency_contents';", $source);
        self::assertStringContainsString('table: self::CURRENCY_TABLE', $source);
    }

    /**
     * SQL table-valued functions such as JSON_TABLE are not tables; quoted or unquoted identifier
     * access through FROM/JOIN/INTO/UPDATE/TABLE is reported.
     *
     * @return list<string>
     */
    private static function referencedTables(string $source): array
    {
        $matches = [];
        preg_match_all('/\b(FROM|JOIN|INTO|(?<!KEY )UPDATE|TABLE)\s+(`?)(\w+)\2(\s*\()?/', $source, $matches, PREG_SET_ORDER);
        $tables = [];
        foreach ($matches as $match) {
            if (in_array($match[1], ['FROM', 'JOIN'], true) && $match[2] === '' && $match[3] === 'JSON_TABLE' && isset($match[4])) {
                continue;
            }
            $tables[] = $match[3];
        }

        return $tables;
    }

    /**
     * Drops whole-line comments (`*`, `/*`, `//`, `--`, `#`): prose may mention a table, only code and SQL access one.
     */
    private static function withoutComments(string $content): string
    {
        return (string) preg_replace('~^\s*(?:\*|/\*|//|--|#).*$~m', '', $content);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function schema(): string
    {
        $sql = file_get_contents(self::root() . '/' . self::SCHEMA);
        self::assertIsString($sql);

        return $sql;
    }

    /**
     * @return array<string, string> table => the text between the parentheses of its CREATE TABLE
     */
    private function tableBodies(): array
    {
        $matches = [];
        preg_match_all('/^CREATE TABLE `(\w+)` \((.*?)\n\) ENGINE/ms', $this->schema(), $matches, PREG_SET_ORDER);
        $bodies = [];
        foreach ($matches as $match) {
            $bodies[$match[1]] = $match[2];
        }
        self::assertSame(self::TABLES, array_keys($bodies));

        return $bodies;
    }

    /**
     * @param list<string> $extensions
     * @return iterable<string>
     */
    private static function files(string $directory, array $extensions): iterable
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo) {
                continue;
            }
            if ($file->isFile() && in_array($file->getExtension(), $extensions, true) && !str_contains($file->getPathname(), '/vendor/') && !str_contains($file->getPathname(), '/node_modules/')) {
                yield $file->getPathname();
            }
        }
    }
}
