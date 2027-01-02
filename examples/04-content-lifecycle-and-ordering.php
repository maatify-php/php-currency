<?php

/**
 * Example 4: content lifecycle, reorder, and Host financial-usage protection.
 *
 * Input -> Public Call -> Result -> Boundary:
 *  - Input:    existing content/currencies, a Host usage checker, and new positions.
 *  - Calls:    updateContent(), deleteContent(), reorder(), update(), createContent().
 *  - Result:   updated content, deleted content, reordered currencies, and protected update refusal.
 *  - Boundary: content identity is immutable; ordering is delegated to maatify/php-persistence;
 *              restricted currency changes fail closed when the Host reports financial use.
 *
 * Environment: see example 01.
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\DeleteCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyCommand;
use Maatify\Currency\Command\UpdateCurrencyContentCommand;
use Maatify\Currency\Contract\CurrencyFinancialUsageCheckerInterface;
use Maatify\Currency\Exception\CurrencyContentNotFoundException;
use Maatify\Currency\Exception\CurrencyPrecisionLockedException;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;

$autoload = getenv('CURRENCY_EXAMPLE_AUTOLOAD');
require is_string($autoload) && $autoload !== '' ? $autoload : __DIR__ . '/../vendor/autoload.php';

$setting = static function (string $name): string {
    $value = getenv($name);
    if (!is_string($value) || $value === '') {
        fwrite(STDERR, "Set {$name} (see the header of example 01).\n");
        exit(2);
    }

    return $value;
};

$usageChecker = new class implements CurrencyFinancialUsageCheckerInterface {
    /** Example Host checker: treats every currency as financially used. */
    public function isUsedFinancially(int $currencyId, string $currencyCode): bool
    {
        return true;
    }
};

$pdo = new PDO(
    $setting('CURRENCY_EXAMPLE_DSN'),
    $setting('CURRENCY_EXAMPLE_USER'),
    $setting('CURRENCY_EXAMPLE_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$reader = new PdoCurrencyQueryReader($pdo);
$commandRepository = new PdoCurrencyCommandRepository($pdo, $reader);
$queries = new CurrencyQueryService(
    $reader,
    new PdoCurrencyDropdownQuery($pdo),
    new PdoCurrencyDecimalPlacesReader($pdo),
);
$commands = new CurrencyCommandService($commandRepository, $reader, $usageChecker);

$codeA = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
do {
    $codeB = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
} while ($codeB === $codeA);
$currencyA = $commands->create(new CreateCurrencyCommand($codeA, '$', 2));
$currencyB = $commands->create(new CreateCurrencyCommand($codeB, '€', 2));
$content = $commands->createContent(new CreateCurrencyContentCommand($currencyA->id, 'ar', 'قديم'));
$commands->createContent(new CreateCurrencyContentCommand($currencyA->id, null, 'Old'));

// Update then delete content; language identity stays immutable.
$renamed = $commands->updateContent(new UpdateCurrencyContentCommand($content->id, 'جديد'));
if ($renamed->name !== 'جديد' || $renamed->languageCode !== 'ar') {
    throw new RuntimeException('Content update failed.');
}
$commands->deleteContent(new DeleteCurrencyContentCommand($content->id));
try {
    $commands->deleteContent(new DeleteCurrencyContentCommand($content->id));
    throw new RuntimeException('Deleting missing content must fail.');
} catch (CurrencyContentNotFoundException) {
    echo "content update/delete and not-found behavior passed\n";
}

// Reorder through maatify/php-persistence Ordering: move B before A.
$commands->reorder($currencyB->id, 1);
$orderedCodes = array_map(
    static fn($item): string => $item->code,
    $queries->dropdownListAll()->items,
);
$positionA = array_search($codeA, $orderedCodes, true);
$positionB = array_search($codeB, $orderedCodes, true);
if ($positionB === false || $positionA === false || $positionB > $positionA) {
    throw new RuntimeException('Reorder did not place currency B before currency A.');
}
echo "reorder passed: " . implode(', ', $orderedCodes) . "\n";

// Restricted change on a financially used currency is refused; symbol-only update is allowed.
do {
    $newCode = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
} while ($newCode === $codeA || $newCode === $codeB);
try {
    $commands->update(new UpdateCurrencyCommand($currencyA->id, $newCode, '$', true, 2));
    throw new RuntimeException('Code change on a financially used currency must be refused.');
} catch (CurrencyPrecisionLockedException) {
    echo "code change refused by financial usage protection\n";
}

$allowed = $commands->update(new UpdateCurrencyCommand($currencyA->id, $codeA, 'US$', true, 2));
if ($allowed->symbol !== 'US$') {
    throw new RuntimeException('Symbol update should be allowed.');
}
