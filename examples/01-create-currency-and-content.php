<?php

/**
 * Example 1: create a structural currency, unlocalized and localized content,
 * read exact content, and observe duplicate refusal.
 *
 * Input -> Public Call -> Result -> Boundary:
 *  - Input:    random ISO-shaped currency code, symbol, minor units, and names.
 *  - Calls:    CurrencyCommandServiceInterface::create(), createContent();
 *              CurrencyQueryServiceInterface::getById().
 *  - Result:   CurrencyDTO and CurrencyContentDTO values; exact-language reads.
 *  - Boundary: no implicit language fallback; content identity is
 *              (currency_id, nullable language_code); duplicate exact identity conflicts.
 *
 * Environment: CURRENCY_EXAMPLE_DSN, CURRENCY_EXAMPLE_USER,
 * CURRENCY_EXAMPLE_PASSWORD point at a fresh MySQL database where
 * schema/currency.sql is installed. CURRENCY_EXAMPLE_AUTOLOAD may name the
 * Composer autoloader (default: ../vendor/autoload.php).
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Exception\CurrencyContentAlreadyExistsException;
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
        fwrite(STDERR, "Set {$name} (see the header of this example).\n");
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
$currency = $commands->create(new CreateCurrencyCommand($code, '$', 2));
if ($currency->displayOrder !== 1) {
    throw new RuntimeException('First currency should receive display_order 1.');
}

// Input -> Public Call -> Result: create unlocalized (NULL) and exact ar content.
$baseContent = $commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
$arabicContent = $commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));
echo "created {$currency->code}: base content {$baseContent->id}, ar content {$arabicContent->id}\n";

// Exact reads: NULL requests the unlocalized row; 'ar' requests Arabic; 'fr' has no fallback.
$base = $queries->getById($currency->id, null);
$arabic = $queries->getById($currency->id, 'ar');
$missing = $queries->getById($currency->id, 'fr');
if ($base->name !== 'US Dollar' || $arabic->name !== 'دولار أمريكي' || $missing->name !== null) {
    throw new RuntimeException('Exact content matching failed or implicit fallback occurred.');
}

// Boundary: duplicate exact (currency_id, language_code) identity is refused.
try {
    $commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'Duplicate'));
    throw new RuntimeException('A duplicate exact content identity must conflict.');
} catch (CurrencyContentAlreadyExistsException) {
    echo "duplicate ar content refused as expected\n";
}
