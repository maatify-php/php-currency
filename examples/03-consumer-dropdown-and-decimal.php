<?php

/**
 * Example 3: consumer active list, exact lookups, dropdown reads, and decimal places.
 *
 * Input -> Public Call -> Result -> Boundary:
 *  - Input:    exact nullable language codes and currency codes.
 *  - Calls:    CurrencyQueryServiceInterface::activeList(), getByCode(),
 *              dropdownListActive(), dropdownFindByCode(), decimalPlacesForCode().
 *  - Result:   DTOs/collections with exact-language names and nullable decimal places.
 *  - Boundary: missing exact content yields a null name, never a silent fallback;
 *              decimal places are independent of is_active.
 *
 * Environment: see example 01.
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Command\UpdateCurrencyStatusCommand;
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
$commands = new CurrencyCommandService($commandRepository, $reader);

$code = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
$currency = $commands->create(new CreateCurrencyCommand($code, '¤', 2));
$commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'Base ' . $code));
$commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'أساس ' . $code));

$arabic = $queries->getByCode($code, 'ar');
$missing = $queries->getByCode($code, 'fr');
if ($arabic->name !== 'أساس ' . $code || $missing->name !== null) {
    throw new RuntimeException('Exact language content contract failed.');
}

$dropdownItem = $queries->dropdownFindByCode($code, 'ar');
if ($dropdownItem === null || $dropdownItem->name !== 'أساس ' . $code || !$dropdownItem->hasContent()) {
    throw new RuntimeException('Dropdown exact lookup failed.');
}
$dropdownMissing = $queries->dropdownFindByCode($code, 'fr');
if ($dropdownMissing === null || $dropdownMissing->name !== null || $dropdownMissing->hasContent()) {
    throw new RuntimeException('Dropdown must not apply implicit fallback.');
}

if ($queries->decimalPlacesForCode(strtolower($code)) !== 2) {
    throw new RuntimeException('Decimal places lookup should normalize code and return 2.');
}
if ($queries->decimalPlacesForCode('ZZZ') !== null) {
    throw new RuntimeException('Unknown currency decimal places must be null.');
}

// Deactivate: activeList/dropdownListActive exclude it; decimalPlacesForCode still returns 2.
$commands->updateStatus(new UpdateCurrencyStatusCommand($currency->id, false));
$activeCodes = array_map(
    static fn($item): string => $item->code,
    $queries->activeList('ar'),
);
if (in_array($code, $activeCodes, true)) {
    throw new RuntimeException('Inactive currency must not appear in activeList.');
}
$activeDropdown = $queries->dropdownListActive('ar');
foreach ($activeDropdown->items as $item) {
    if ($item->code === $code) {
        throw new RuntimeException('Inactive currency must not appear in dropdownListActive.');
    }
}
if ($queries->decimalPlacesForCode($code) !== 2) {
    throw new RuntimeException('Decimal places must remain independent of is_active.');
}
echo "consumer, dropdown, and decimal-place checks passed for {$code}\n";
