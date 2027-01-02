<?php

/**
 * External consumer workflow for the Consumer Verification Harness
 * (Testing Standard §3.4 and CI Workflow Standard §2.2).
 *
 * This file is copied into a clean Composer consumer project created outside
 * the Package root. It requires only the consumer project's own production
 * autoloader and imports only the documented public API of maatify/php-currency.
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyNotFoundException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Missing consumer Composer autoloader: {$autoload}\n");
    exit(2);
}

require $autoload;

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

// Prove the production PSR-4 autoload resolves the installed artifact, not repository source.
$serviceClass = new ReflectionClass(CurrencyCommandService::class);
$serviceFile = $serviceClass->getFileName();
if (!is_string($serviceFile)) {
    throw new RuntimeException('Installed service class must have a source file.');
}
$artifactSource = realpath(__DIR__ . '/vendor/maatify/php-currency/src');
if ($artifactSource === false) {
    throw new RuntimeException('Installed artifact src directory must exist in consumer vendor.');
}
$resolvedServiceFile = realpath($serviceFile);
if ($resolvedServiceFile === false || !str_starts_with($resolvedServiceFile, $artifactSource . DIRECTORY_SEPARATOR)) {
    throw new RuntimeException('Production autoload must resolve classes from the installed consumer artifact.');
}
$expect(
    !class_exists('Maatify\\Currency\\Tests\\Unit\\DTO\\CurrencyDTOTest'),
    'Consumer production autoload must not expose package autoload-dev test classes.',
);
$expect(
    !class_exists('Maatify\\Currency\\Tests\\Unit\\Service\\CurrencyCommandServiceTest'),
    'Consumer production autoload must not expose package test namespace classes.',
);

$setting = static function (string $name): string {
    $value = getenv($name);
    if (!is_string($value) || $value === '') {
        fwrite(STDERR, "Set {$name} before running the consumer workflow.\n");
        exit(2);
    }

    return $value;
};

$dsn = $setting('CURRENCY_CONSUMER_DB_DSN');
$user = $setting('CURRENCY_CONSUMER_DB_USER');
$password = $setting('CURRENCY_CONSUMER_DB_PASSWORD');

$splitSql = static function (string $sql): array {
    $statements = [];
    $current = '';
    $length = strlen($sql);
    $quote = null;
    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : null;
        if ($quote === null) {
            if ($char === '/' && $next === '*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    break;
                }
                $i = $end + 1;
                continue;
            }
            if ($char === '-' && $next === '-') {
                $end = strpos($sql, "\n", $i + 2);
                if ($end === false) {
                    break;
                }
                $i = $end;
                continue;
            }
            if ($char === "'" || $char === '`' || $char === '"') {
                $quote = $char;
                $current .= $char;
                continue;
            }
            if ($char === ';') {
                $statement = trim($current);
                if ($statement !== '') {
                    $statements[] = $statement;
                }
                $current = '';
                continue;
            }
            $current .= $char;
            continue;
        }
        $current .= $char;
        if ($char === '\\' && $quote === "'" && $i + 1 < $length) {
            $current .= $sql[++$i];
            continue;
        }
        if ($char === $quote) {
            $quote = null;
        }
    }
    $statement = trim($current);
    if ($statement !== '') {
        $statements[] = $statement;
    }

    return $statements;
};

$pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// Install the artifact-owned schema asset from the installed package over clean package state.
$schemaPath = __DIR__ . '/vendor/maatify/php-currency/schema/currency.sql';
$expect(is_file($schemaPath), 'Installed artifact must ship schema/currency.sql.');
$pdo->exec('DROP TABLE IF EXISTS `maa_currency_currency_contents`');
$pdo->exec('DROP TABLE IF EXISTS `maa_currency_currencies`');
$schemaSql = file_get_contents($schemaPath);
if (!is_string($schemaSql)) {
    throw new RuntimeException('Installed schema asset must be readable.');
}
foreach ($splitSql($schemaSql) as $statement) {
    $pdo->exec($statement);
}

$reader = new PdoCurrencyQueryReader($pdo);
$commandRepository = new PdoCurrencyCommandRepository($pdo, $reader);
$queries = new CurrencyQueryService(
    $reader,
    new PdoCurrencyDropdownQuery($pdo),
    new PdoCurrencyDecimalPlacesReader($pdo),
);
$usageChecker = new class implements CurrencyFinancialUsageCheckerInterface {
    public function isUsedFinancially(int $currencyId, string $currencyCode): bool
    {
        return true;
    }
};
$commands = new CurrencyCommandService($commandRepository, $reader, $usageChecker);

// Structural currency creation and exact-language content.
$usd = $commands->create(new CreateCurrencyCommand('usd', '$', 2));
$expect($usd->code === 'USD', 'Currency code must be normalized to uppercase.');
$expect($usd->displayOrder === 1, 'First currency must receive display_order 1.');
$expect($usd->name === null, 'A new structural currency has no content name yet.');

$base = $commands->createContent(new CreateCurrencyContentCommand($usd->id, null, 'US Dollar'));
$arabic = $commands->createContent(new CreateCurrencyContentCommand($usd->id, 'ar', 'دولار أمريكي'));
$expect($base->languageCode === null && $base->name === 'US Dollar', 'Unlocalized content must round-trip.');
$expect($arabic->languageCode === 'ar' && $arabic->name === 'دولار أمريكي', 'Arabic content must round-trip.');
$expect($queries->getById($usd->id, null)->name === 'US Dollar', 'Unlocalized exact read must return the base name.');
$expect($queries->getById($usd->id, 'ar')->name === 'دولار أمريكي', 'Exact Arabic read must return Arabic content.');
$expect($queries->getById($usd->id, 'fr')->name === null, 'Missing exact language must not fall back.');
$expect($queries->findContent($usd->id, 'fr') === null, 'Missing exact content lookup must return null.');

$duplicateRefused = false;
try {
    $commands->createContent(new CreateCurrencyContentCommand($usd->id, 'ar', 'Duplicate'));
} catch (CurrencyContentAlreadyExistsException) {
    $duplicateRefused = true;
}
$expect($duplicateRefused, 'Duplicate exact content identity must be refused.');

$eur = $commands->create(new CreateCurrencyCommand('eur', '€', 2));
$jpy = $commands->create(new CreateCurrencyCommand('jpy', '¥', 0, false));
$expect($eur->displayOrder === 2 && $jpy->displayOrder === 3, 'Creation must allocate contiguous positions.');
$commands->createContent(new CreateCurrencyContentCommand($eur->id, null, 'Euro'));
$commands->createContent(new CreateCurrencyContentCommand($eur->id, 'ar', 'يورو'));
$commands->createContent(new CreateCurrencyContentCommand($jpy->id, null, 'Yen'));
$commands->createContent(new CreateCurrencyContentCommand($jpy->id, 'ar', 'ين'));

// Management pagination through the shared persistence paginator.
$currencyPage = $queries->paginateCurrencies(
    new CurrencyListCriteriaDTO(languageCode: 'ar', search: 'USD', isActive: true),
    new PageRequest(),
);
$expect($currencyPage->total === 3 && $currencyPage->filtered === 1, 'Currency page counts must reflect criteria.');
$expect($currencyPage->data[0]->code === 'USD', 'Search must match the normalized currency code.');
$expect($currencyPage->data[0]->name === 'دولار أمريكي', 'Currency page must expose exact-language name.');

$contentPage = $queries->paginateContents(
    $usd->id,
    new CurrencyContentListCriteriaDTO(languageCode: 'ar'),
    new PageRequest(page: 1, perPage: 10, sortBy: 'name', sortDirection: 'ASC'),
);
$expect($contentPage->filtered === 1 && $contentPage->data[0]->languageCode === 'ar', 'Content page must filter by exact language.');

// Consumer and dropdown reads with exact nullable language identity.
$activeCodes = array_map(
    static fn($currency): string => $currency->code,
    $queries->activeList('ar'),
);
$expect($activeCodes === ['USD', 'EUR'], 'Active list must exclude inactive currencies and keep display order.');

$dropdownMissing = $queries->dropdownFindByCode('usd', 'fr');
$expect(
    $dropdownMissing !== null && $dropdownMissing->name === null && !$dropdownMissing->hasContent(),
    'Dropdown exact lookup must not apply implicit fallback.',
);
$dropdownItem = $queries->dropdownFindById($usd->id, 'ar');
$expect(
    $dropdownItem !== null && $dropdownItem->name === 'دولار أمريكي' && $dropdownItem->hasContent(),
    'Dropdown exact lookup must return the requested language content.',
);
$activeDropdownCodes = array_map(
    static fn($item): string => $item->code,
    $queries->dropdownListActive('ar')->items,
);
$expect($activeDropdownCodes === ['USD', 'EUR'], 'Active dropdown must include active currencies only.');
$allDropdownCodes = array_map(
    static fn($item): string => $item->code,
    $queries->dropdownListAll(null)->items,
);
$expect($allDropdownCodes === ['USD', 'EUR', 'JPY'], 'All dropdown must include every currency in display order.');
$expect($queries->getByCode('usd', 'ar')->id === $usd->id, 'Code lookup must normalize the requested code.');
$expect($queries->decimalPlacesForCode(' usd ') === 2, 'Decimal places must normalize the code.');
$expect($queries->decimalPlacesForCode('ZZZ') === null, 'Unknown decimal places must be null.');

// Financial-usage protection allows symbol changes and refuses restricted changes.
$updated = $commands->update(new UpdateCurrencyCommand($usd->id, 'USD', 'US$', true, 2));
$expect($updated->symbol === 'US$', 'Symbol-only update on a used currency must be allowed.');

$codeLocked = false;
try {
    $commands->update(new UpdateCurrencyCommand($usd->id, 'USX', 'US$', true, 2));
} catch (CurrencyPrecisionLockedException) {
    $codeLocked = true;
}
$expect($codeLocked, 'Code change on a financially used currency must be refused.');

$precisionLocked = false;
try {
    $commands->update(new UpdateCurrencyCommand($usd->id, 'USD', 'US$', true, 3));
} catch (CurrencyPrecisionLockedException) {
    $precisionLocked = true;
}
$expect($precisionLocked, 'Precision change on a financially used currency must be refused.');

// Ordering through persistence integration.
$commands->reorder($jpy->id, 1);
$orderedCodes = array_map(
    static fn($item): string => $item->code,
    $queries->dropdownListAll(null)->items,
);
$expect($orderedCodes === ['JPY', 'USD', 'EUR'], 'Reorder must move the target and preserve contiguous order.');

// Status update hides the currency from active reads but keeps decimal lookup available.
$updatedStatus = $commands->updateStatus(new UpdateCurrencyStatusCommand($usd->id, false));
$expect(!$updatedStatus->isActive, 'Status update must deactivate the currency.');
$activeAfterStatus = array_map(
    static fn($currency): string => $currency->code,
    $queries->activeList('ar'),
);
$expect($activeAfterStatus === ['EUR'], 'Inactive currency must leave active reads.');
$expect($queries->decimalPlacesForCode('USD') === 2, 'Decimal places must be independent of is_active.');

// Content lifecycle and missing-content failure.
$renamed = $commands->updateContent(new UpdateCurrencyContentCommand($arabic->id, 'دولار'));
$expect($renamed->name === 'دولار' && $renamed->languageCode === 'ar', 'Content update must preserve language identity.');
$commands->deleteContent(new DeleteCurrencyContentCommand($base->id));
$missingContent = false;
try {
    $commands->deleteContent(new DeleteCurrencyContentCommand($base->id));
} catch (CurrencyContentNotFoundException) {
    $missingContent = true;
}
$expect($missingContent, 'Deleting missing content must raise CurrencyContentNotFoundException.');

// Host-owned transaction joins package writes and controls rollback.
$pdo->beginTransaction();
$rollbackCurrency = $commands->create(new CreateCurrencyCommand('cad', 'C$', 2));
$expect($queries->getById($rollbackCurrency->id, null)->code === 'CAD', 'Package writes must be visible inside the Host transaction.');
$pdo->rollBack();
$rolledBack = false;
try {
    $queries->getById($rollbackCurrency->id, null);
} catch (CurrencyNotFoundException) {
    $rolledBack = true;
}
$expect($rolledBack, 'Caller-owned transaction rollback must discard package writes.');

echo "Consumer Verification Harness workflow PASSED\n";
