# Usage Guide

This guide shows how a Host application consumes `maatify/php-currency`. The technical contract — the complete Public Runtime API and its guarantees — is owned by the [Package Reference](../../CURRENCY_PACKAGE_REFERENCE.md); this guide does not redefine it. Runnable code is in [`examples/`](../../examples/).

## Fit

Use `maatify/php-currency` when your Host needs ISO 4217 currency records stored in MySQL through its own PDO connection, with:

- structural currency rows (code, symbol, minor units, activation, display order);
- unlocalized and exact-language currency names with explicit `NULL`/language identity, without implicit fallback; and
- typed management listing/pagination, consumer reads, dropdown reads, and decimal-place lookups through stable PHP contracts.

It does not fit if you need exchange rates, pricing, financial ledger tables, HTTP routes, UI, dashboards, exports, or an owned language registry; those stay with the Host or other packages. See the Package Reference for ownership boundaries and non-goals.

## Requirements

- PHP `^8.4` with `ext-pdo` and `ext-pdo_mysql` (CI verifies PHP 8.4, 8.5, and 8.6).
- MySQL `8.0.16` or later with [`schema/currency.sql`](../../schema/currency.sql) installed on a fresh database. The schema creates exactly two `maa_currency_` tables and defines no triggers, routines, or seed data.
- A Host-owned `PDO` connection in exception mode (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`).
- Dependencies: `maatify/exceptions` `^1.1`, `maatify/php-persistence` `^1.2`. No language package dependency is required.
- The Host owns semantic language support, locale fallback, database credentials, access control, and request limits.

## Non-goals

- No HTTP controllers, routes, middleware, dashboards, or exports.
- No Host table foreign keys or joins and no language package or language-table dependency.
- No implicit language fallback: requesting a missing exact content identity returns no name (`null`), and the Host decides fallback or presentation.
- No stored exchange rates, financial usage tables, or audit history. Financial usage is answered by the Host through `CurrencyFinancialUsageCheckerInterface`.

## Setup

```php
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;

$pdo = new PDO($dsn, $user, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);

$reader = new PdoCurrencyQueryReader($pdo);
$commandRepository = new PdoCurrencyCommandRepository($pdo, $reader);
$dropdown = new PdoCurrencyDropdownQuery($pdo);
$decimalPlaces = new PdoCurrencyDecimalPlacesReader($pdo);

$queries = new CurrencyQueryService($reader, $dropdown, $decimalPlaces);
// Optional Host implementation of CurrencyFinancialUsageCheckerInterface.
// When omitted, restricted changes fail closed.
$commands = new CurrencyCommandService($commandRepository, $reader, $usageChecker ?? null);
```

The Package is framework-agnostic and provides no container bindings; the Host wires these collaborators through its own runtime.

## Capability map

| Consumer capability | Walkthrough | Example |
|---|---|---|
| Install the schema | [Setup](#setup) and [`schema/README.md`](../../schema/README.md) | — |
| Create a structural currency and unlocalized/localized content | [1. Create currency and content](#1-create-currency-and-content) | [`01-create-currency-and-content.php`](../../examples/01-create-currency-and-content.php) |
| Read exact content with no implicit fallback | [2. Read exact content](#2-read-exact-content) | [`01-create-currency-and-content.php`](../../examples/01-create-currency-and-content.php) |
| Update currency, status, and financial-use protection | [3. Update currency and protection](#3-update-currency-and-protection) | [`04-content-lifecycle-and-ordering.php`](../../examples/04-content-lifecycle-and-ordering.php) |
| Update/delete content and handle duplicate/not-found failures | [4. Content lifecycle](#4-content-lifecycle) | [`04-content-lifecycle-and-ordering.php`](../../examples/04-content-lifecycle-and-ordering.php) |
| List/search/filter and paginate currencies or content | [5. Management pagination](#5-management-pagination) | [`02-management-pagination.php`](../../examples/02-management-pagination.php) |
| Consumer active list, exact lookups, dropdown reads, decimal places | [6. Consumer, dropdown, decimal reads](#6-consumer-dropdown-decimal-reads) | [`03-consumer-dropdown-and-decimal.php`](../../examples/03-consumer-dropdown-and-decimal.php) |
| Reorder currencies through persistence Ordering | [7. Reorder](#7-reorder) | [`04-content-lifecycle-and-ordering.php`](../../examples/04-content-lifecycle-and-ordering.php) |
| Failure handling and transaction ownership | [8. Failures and transactions](#8-failures-and-transactions) | All examples |

## 1. Create currency and content

- **Input:** currency `code`, `symbol`, `decimalPlaces` (0..4), optional `isActive`; then `currencyId`, nullable `languageCode`, and `name` for content.
- **Public call:** `CurrencyCommandServiceInterface::create(new CreateCurrencyCommand(...))`, then `createContent(new CreateCurrencyContentCommand(...))`.
- **Result:** a `CurrencyDTO` with assigned `displayOrder` (via `maatify/php-persistence` Ordering), then a `CurrencyContentDTO`. `language_code = NULL` is the unlocalized content identity; a non-NULL language code is exact-language content.
- **Boundary:** `CreateCurrencyCommand` and `CreateCurrencyContentCommand` are `final readonly` self-validating value objects: the constructor validates a three-letter ASCII ISO 4217 `code`, non-blank `symbol`/`name`, non-blank `languageCode` when non-null, positive `currencyId`, and `decimalPlaces` 0..4; schema length and uniqueness constraints remain enforced at the database boundary. `code` is normalized uppercase and unique; creating content requires an existing currency; duplicate exact `(currency_id, language_code)` identity raises `CurrencyContentAlreadyExistsException`. The Host owns semantic language validation. Names are not part of the structural currency create/update commands.

```php
$currency = $commands->create(new CreateCurrencyCommand('usd', '$', 2));
$base = $commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
$arabic = $commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));
```

## 2. Read exact content

- **Input:** currency identity and an optional exact `languageCode` (`null` = unlocalized `language_code IS NULL`).
- **Public call:** `CurrencyQueryServiceInterface::getById($id, $languageCode)` / `getByCode($code, $languageCode)`; management exact lookup via `CurrencyManagementQueryServiceInterface::findContent($currencyId, $languageCode)`.
- **Result:** `CurrencyDTO` with nullable `name` and `languageCode` (requested exact identity), or `CurrencyContentDTO` for exact content.
- **Boundary:** no implicit language fallback. If no content row exists for the requested exact identity, `name` is null (or `findContent` returns null). The Host applies fallback/locale policy.

```php
$base = $queries->getById($currency->id, null); // name: "US Dollar"
$arabic = $queries->getById($currency->id, 'ar'); // name: "دولار أمريكي"
$missing = $queries->getById($currency->id, 'fr'); // name: null
```

## 3. Update currency and protection

- **Input:** `UpdateCurrencyCommand($id, $code, $symbol, $isActive, ?$decimalPlaces)`; status via `UpdateCurrencyStatusCommand($id, $isActive)`.
- **Public call:** `CurrencyCommandServiceInterface::update()` / `updateStatus()`.
- **Result:** updated structural `CurrencyDTO`.
- **Boundary:** `UpdateCurrencyCommand` validates positive `id`, a three-letter ASCII ISO 4217 `code`, non-blank `symbol`, and `decimalPlaces` 0..4 or `null` in its constructor; `UpdateCurrencyStatusCommand` validates positive `id`. `display_order` is never changed by update; `reorder()` owns movement. A `null` `decimal_places` leaves the stored value untouched. Changing `code` or a configured `decimal_places` to a different configured value on a financially used currency is refused with `CurrencyPrecisionLockedException`; no bound `CurrencyFinancialUsageCheckerInterface` fails closed. First-time `NULL -> value` setup is allowed.

```php
// Refuses code or configured value-to-value changes on used currencies.
$updated = $commands->update(new UpdateCurrencyCommand($currency->id, 'USD', '$', true, 2));
```

## 4. Content lifecycle

- **Input:** content id and new name for update; content id for delete; exact `(currencyId, languageCode)` for duplicate checks.
- **Public call:** `CurrencyCommandServiceInterface::updateContent(new UpdateCurrencyContentCommand($contentId, $name))` / `deleteContent(new DeleteCurrencyContentCommand($contentId))`.
- **Result:** updated `CurrencyContentDTO` or `void` after hard delete.
- **Boundary:** `UpdateCurrencyContentCommand` and `DeleteCurrencyContentCommand` validate positive `contentId` and non-blank `name` (for updates) in their constructors. Currency and language identity are immutable after creation. Missing content raises `CurrencyContentNotFoundException`. Deleting content never promotes or creates a fallback row.

```php
$renamed = $commands->updateContent(new UpdateCurrencyContentCommand($arabic->id, 'دولار'));
$commands->deleteContent(new DeleteCurrencyContentCommand($base->id));
```

## 5. Management pagination

- **Input:** `CurrencyListCriteriaDTO` / `CurrencyContentListCriteriaDTO` plus `maatify/php-persistence` `PageRequest(page, perPage, sortBy, sortDirection)`. Criteria constructors validate supplied filters (non-blank text, three-letter ASCII code, positive id), and `paginateContents()` requires a positive `currencyId`; invalid input raises `CurrencyInvalidArgumentException` before persistence.
- **Public call:** `CurrencyManagementQueryServiceInterface::paginateCurrencies($criteria, $pageRequest)` / `paginateContents($currencyId, $criteria, $pageRequest)`.
- **Result:** `PageResultDTO` canonically carrying `data`, `page`, `perPage`, `total`, `filtered`, pagination metadata, and resolved sort key/direction.
- **Boundary:** pagination mechanics are delegated to `PdoPaginator` (`maatify/php-persistence`); the Package owns criteria, SQL, row mapping, and visibility. Currency page size defaults to 20 (min 1, max 200); default sort `display_order ASC`, tie `id ASC`; currency sort keys `id`, `code`, `symbol`, `display_order`, `name`, `is_active`. Content page default sort `id ASC`; allowed keys `id`, `language_code`, `name`. `total` is the unfiltered collection count and `filtered` is the criteria-matching count; count and data are separate reads with no cross-read snapshot guarantee.

```php
use Maatify\Currency\Criteria\CurrencyListCriteriaDTO;
use Maatify\PhpPersistence\Pagination\Criteria\PageRequest;

$page = $queries->paginateCurrencies(
    new CurrencyListCriteriaDTO(languageCode: 'ar', search: 'USD'),
    new PageRequest(page: 1, perPage: 20, sortBy: 'display_order', sortDirection: 'ASC'),
);
// $page->data, $page->total, $page->filtered, $page->totalPages, ...
```

## 6. Consumer, dropdown, decimal reads

- **Input:** optional exact nullable `languageCode`, currency id/code, or currency code for decimal places.
- **Public call:** `activeList()`, `getById()`, `getByCode()`, `dropdownFindById()`, `dropdownFindByCode()`, `dropdownListAll()`, `dropdownListActive()`, `decimalPlacesForCode()`.
- **Result:** `list<CurrencyDTO>`, `CurrencyDTO`, nullable `CurrencyDropdownItemDTO`, `CurrencyDropdownCollectionDTO`, or `?int` decimal places.
- **Boundary:** exact nullable content matching applies everywhere; missing content yields `name = null`/`hasContent() = false`, never a silent fallback. Positive identifiers and non-blank non-null language codes are validated at the service entry point. Dropdown queries are ordered `display_order ASC, id ASC`; `dropdownListActive` returns active rows only and all dropdown lists are unbounded. `decimalPlacesForCode` trims/uppercases the code and returns null when unknown or unconfigured, independent of `is_active`.

```php
$active = $queries->activeList('ar');
$dropdown = $queries->dropdownListActive('ar');
$places = $queries->decimalPlacesForCode('usd');
```

## 7. Reorder

- **Input:** positive currency id and positive target position (`id >= 1`, `newOrder >= 1`).
- **Public call:** `CurrencyCommandServiceInterface::reorder($id, $newOrder)`.
- **Result:** `void`; order moves or is already at the requested/clamped position.
- **Boundary:** movement delegates to `maatify/php-persistence` Ordering (`ScopedOrderingManager::moveWithinScope`); clamping, range shifting, scope locking, and transaction/savepoint ownership belong to persistence. Repository returns `bool` (`false` only for a missing target); the service converts it to `CurrencyNotFoundException`. Invalid `id` or `newOrder < 1` raises `CurrencyInvalidArgumentException`.

```php
$commands->reorder($currency->id, 1);
```

## 8. Failures and transactions

- All package-defined failures implement `Maatify\Currency\Exception\CurrencyExceptionInterface` and extend `maatify/exceptions` families. Catch specific exceptions or the marker; see the Package Reference for the complete table.
- Repository outcomes: `create()`/`createContent()` return verified generated integer identities; `update()`/`updateStatus()`/`updateContent()` return changed-state booleans (`false` is not proof of absence); `deleteContent()` returns whether a row was deleted; `reorder()` returns `false` only for a proven missing target.
- Duplicate identities: `CurrencyCodeAlreadyExistsException` (currency code) and `CurrencyContentAlreadyExistsException` (exact content identity).
- Missing identities: `CurrencyNotFoundException` and `CurrencyContentNotFoundException`.
- Validation and protection: `CurrencyInvalidArgumentException` (blank required command/criteria/query field, non-positive Host ID, invalid three-letter code, decimal places outside 0..4, invalid criteria filter, `newOrder < 1`) and `CurrencyPrecisionLockedException`.
- Stored-data integrity: `CurrencyHydrationException` when a persisted row or scalar has a missing, mistyped, or out-of-range value; rows are never silently skipped or cast.
- Storage/ordering: `CurrencyPersistenceException` wraps PDO prepare/execution/fetch failures with the original `PDOException` preserved as `previous`, and covers an ordering move reported as undone for an existing target. MySQL duplicate-key failures (`errorInfo` SQLSTATE `23000`, driver code `1062`) map to the named conflict exceptions with the original driver exception preserved as `previous`; other PDO failures are not classified as conflicts.
- External throwables: exceptions from delegated `maatify/php-persistence` operations (`OrderingExecutionException`, `TransactionExecutionException`, `PaginationExecutionException`, and related package exceptions) and exceptions raised by your `CurrencyFinancialUsageCheckerInterface` callback propagate unchanged; they are not package-defined exceptions and do not implement `CurrencyExceptionInterface`. Arbitrary `Throwable` instances are not blindly wrapped.
- The Host owns its transaction on the provided PDO. Operations that use `PdoTransactionRunner` (cursor creation, locked update/status, ordering) join a caller-owned transaction and do not commit it; standalone calls commit their own transaction. For a live **MySQL** connection, use the schema shipped for this repository on a fresh database; do not reuse data from earlier schema drafts.
- Concurrency: standalone `create()` uses bounded persistence deadlock replay (up to 3 MySQL deadlocks); `reorder()`, `update()`, `updateStatus()`, and caller-owned transactions are not replayed. MySQL deadlocks (1213) and lock-wait timeouts (1205) stay with the Host for retry/serialization; PDO failures on all package storage paths, including lock acquisition, surface as `CurrencyPersistenceException` preserving the driver exception as `previous`. Concurrent `update()`/`updateStatus()` calls serialize on the locked currency row, and concurrent `reorder()` calls serialize through the persistence ordering scope lock. Successful concurrent creations/reorders preserve the unique contiguous `display_order` sequence.

## Examples

All examples use the production Composer autoload and the public contract only. To smoke-run every example against the repository-owned disposable MySQL database (Docker required; the script applies `schema/currency.sql` and tears everything down):

```bash
composer verify:examples
```

To run one example against your own disposable MySQL database with `schema/currency.sql` installed:

```bash
export CURRENCY_EXAMPLE_DSN='mysql:host=127.0.0.1;port=3306;dbname=currency_example;charset=utf8mb4'
export CURRENCY_EXAMPLE_USER='...'
export CURRENCY_EXAMPLE_PASSWORD='...'
php examples/01-create-currency-and-content.php
```

`CURRENCY_EXAMPLE_AUTOLOAD` may name another Composer autoloader; the default is `vendor/autoload.php` relative to the repository root. `scripts/with-integration-db.sh` owns the temporary Compose project lifecycle (`compose.integration.yaml`) for the smoke gate.

For external-consumer verification, `scripts/verify-consumer.sh` (and `composer verify:consumer`) creates a clean Composer consumer project outside the Package root, installs `maatify/php-currency` as a dependency using its production autoload, applies the installed artifact's `schema/currency.sql`, and runs the documented public API workflow twice from clean states against disposable MySQL.
