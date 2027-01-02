<?php

/**
 * Example 2: management pagination with typed criteria and persistence pagination.
 *
 * Input -> Public Call -> Result -> Boundary:
 *  - Input:    typed CurrencyListCriteriaDTO / CurrencyContentListCriteriaDTO and PageRequest.
 *  - Calls:    CurrencyManagementQueryServiceInterface::paginateCurrencies(), paginateContents().
 *  - Result:   PageResultDTO with data, page metadata, total/filtered counts, and sort metadata.
 *  - Boundary: pagination mechanics are delegated to maatify/php-persistence's PdoPaginator;
 *              count and data are separate reads with no cross-read snapshot guarantee.
 *
 * Environment: see example 01.
 */

declare(strict_types=1);

use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Criteria\CurrencyContentListCriteriaDTO;
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;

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

$currencies = [];
$usedCodes = [];
for ($i = 0; $i < 3; $i++) {
    do {
        $code = chr(random_int(65, 90)) . chr(random_int(65, 90)) . chr(random_int(65, 90));
    } while (in_array($code, $usedCodes, true));
    $usedCodes[] = $code;
    $currency = $commands->create(new CreateCurrencyCommand($code, '$', 2, $i !== 2));
    $commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'Currency ' . $code));
    $commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'عملة ' . $code));
    $currencies[] = $currency;
}

// Page currencies filtered by exact-language content join and active flag.
$page = $queries->paginateCurrencies(
    new CurrencyListCriteriaDTO(languageCode: 'ar', isActive: true),
    new PageRequest(page: 1, perPage: 2, sortBy: 'display_order', sortDirection: 'ASC'),
);
if ($page->page !== 1 || $page->perPage !== 2 || count($page->data) > 2) {
    throw new RuntimeException('Unexpected currency pagination metadata.');
}
if ($page->filtered < 2 || $page->total < 3) {
    throw new RuntimeException('Unexpected currency page counts.');
}
echo "currency page: page={$page->page} perPage={$page->perPage} total={$page->total} filtered={$page->filtered}\n";

// Page stored content rows of one currency.
$contentPage = $queries->paginateContents(
    $currencies[0]->id,
    new CurrencyContentListCriteriaDTO(),
    new PageRequest(page: 1, perPage: 10, sortBy: 'id', sortDirection: 'ASC'),
);
if ($contentPage->filtered !== 2 || count($contentPage->data) !== 2) {
    throw new RuntimeException('Expected two stored content rows for the first currency.');
}
echo "content page: total={$contentPage->total} filtered={$contentPage->filtered}\n";
