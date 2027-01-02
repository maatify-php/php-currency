<div align="center">

# Maatify Currency

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://www.maatify.dev/company-profile/maatify_logo_white.svg">
  <source media="(prefers-color-scheme: light)" srcset="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
  <img alt="Maatify.dev" src="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
</picture>

[![Status](https://img.shields.io/badge/Status-Release%20Candidate-blue)](CHANGELOG.md)
[![Version](https://img.shields.io/badge/Version-1.0.0--rc.1-blue)](https://packagist.org/packages/maatify/php-currency)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-8892BF)](composer.json)
[![License](https://img.shields.io/badge/License-Proprietary-green)](LICENSE)
[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-brightgreen)](docs/CI_VERIFICATION.md)

[![Packagist](https://img.shields.io/badge/Packagist-maatify%2Fphp--currency-orange)](https://packagist.org/packages/maatify/php-currency)
[![Monthly Downloads](https://img.shields.io/packagist/dm/maatify/php-currency)](https://packagist.org/packages/maatify/php-currency)
[![Total Downloads](https://img.shields.io/packagist/dt/maatify/php-currency)](https://packagist.org/packages/maatify/php-currency)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-blueviolet)](https://github.com/Maatify-ltd)

[![Usage Guide](https://img.shields.io/badge/Docs-Usage%20Guide-informational)](docs/guides/USAGE_GUIDE.md)
[![Examples](https://img.shields.io/badge/Docs-Examples-informational)](examples/)
[![Package Reference](https://img.shields.io/badge/Docs-Package%20Reference-informational)](CURRENCY_PACKAGE_REFERENCE.md)
[![Changelog](https://img.shields.io/badge/Docs-Changelog-informational)](CHANGELOG.md)
[![Security Policy](https://img.shields.io/badge/Docs-Security%20Policy-informational)](SECURITY.md)
[![Contributing Guide](https://img.shields.io/badge/Docs-Contributing%20Guide-informational)](CONTRIBUTING.md)

ISO 4217 currency management with direct PDO repositories: structural currencies, exact-language content, management pagination, consumer and dropdown reads, and persistence-backed ordering.

</div>

---

## Key Features

- Manage structural currency rows with ISO 4217 codes, symbols, minor units, activation, and display order.
- Store unlocalized and exact-language names in a unified content relation keyed by `(currency_id, nullable language_code)`; no implicit language fallback.
- Provide typed management criteria and paginated reads through `maatify/php-persistence` (`PageRequest`, `PageResultDTO`), with ordering and transaction integration from the same package.
- Expose explicit service, repository, dropdown, decimal-places, and Host-boundary contracts for consumer and management integration.
- Ship a package-owned MySQL schema with `maa_currency_` tables, documented policies, and column comments.

## Requirements

- PHP `^8.4` with `ext-pdo` and `ext-pdo_mysql` (verified on PHP 8.4, 8.5, and 8.6 in CI).
- MySQL `8.0.16` or later with [`schema/currency.sql`](schema/currency.sql) installed on a fresh database.
- Runtime dependencies: `maatify/exceptions` `^1.1` and `maatify/php-persistence` `^1.2`.
- A `PDO` connection in exception mode (`PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`), supplied and owned by the Host.
- No language package is required: language identity is Host-owned, and the Package never reads, joins, creates, or drops a Host language table.

## Installation

Release Candidate `1.0.0-rc.1` is published on Packagist. Install the exact published pre-release:

```bash
composer require maatify/php-currency:1.0.0-rc.1
```

This Release Candidate is prepared for the intended `1.0.0` Stable line and does not establish a Stable support line; see [SECURITY.md](SECURITY.md). For source-based work, point a Composer path or VCS repository at this repository and resolve the package accordingly.

Create a fresh database and apply the package schema:

```bash
mysql --user=<user> --password --database=<fresh_database> < schema/currency.sql
```

See [`schema/README.md`](schema/README.md) for schema policies and database requirements.

## Quick Usage

```php
use Maatify\Currency\Command\CreateCurrencyCommand;
use Maatify\Currency\Command\CreateCurrencyContentCommand;
use Maatify\Currency\Repository\Pdo\PdoCurrencyCommandRepository;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDecimalPlacesReader;
use Maatify\Currency\Repository\Pdo\PdoCurrencyDropdownQuery;
use Maatify\Currency\Repository\Pdo\PdoCurrencyQueryReader;
use Maatify\Currency\Service\CurrencyCommandService;
use Maatify\Currency\Service\CurrencyQueryService;

// $pdo: Host PDO connection with PDO::ERRMODE_EXCEPTION, on a database with schema/currency.sql installed.
$reader = new PdoCurrencyQueryReader($pdo);
$commandRepository = new PdoCurrencyCommandRepository($pdo, $reader);
$dropdown = new PdoCurrencyDropdownQuery($pdo);
$decimalPlaces = new PdoCurrencyDecimalPlacesReader($pdo);

$queries = new CurrencyQueryService($reader, $dropdown, $decimalPlaces);
// The third argument is an optional Host implementation of
// CurrencyFinancialUsageCheckerInterface; omitting it fails closed for restricted changes.
$commands = new CurrencyCommandService($commandRepository, $reader);

$currency = $commands->create(new CreateCurrencyCommand('usd', '$', 2));
$commands->createContent(new CreateCurrencyContentCommand($currency->id, null, 'US Dollar'));
$commands->createContent(new CreateCurrencyContentCommand($currency->id, 'ar', 'دولار أمريكي'));

$english = $queries->getById($currency->id, null);
$arabic = $queries->getById($currency->id, 'ar');
$missing = $queries->getById($currency->id, 'fr'); // name is null: no implicit language fallback
```

Runnable versions are in [`examples/`](examples/); the walkthroughs are in the [Usage Guide](docs/guides/USAGE_GUIDE.md).

## Public Runtime API

The Package is framework-agnostic. The Host wires the services and owns the PDO connection, language policy, and any routing or UI layer.

| Contract | Capabilities |
|---|---|
| `CurrencyCommandServiceInterface` | Create/update/status/reorder currencies; create/update/delete exact-language content |
| `CurrencyManagementQueryServiceInterface` | Paginate currencies and content with typed criteria and `maatify/php-persistence` pagination; exact content lookups |
| `CurrencyQueryServiceInterface` | Active list, exact lookups, dropdown reads, decimal-places read |
| `CurrencyCommandRepositoryInterface`, `CurrencyQueryReaderInterface`, `CurrencyWriteScopeInterface`, `CurrencyDropdownQueryInterface`, `CurrencyDecimalPlacesReaderInterface` | Persistence and read boundaries implemented by PDO repositories |
| `CurrencyFinancialUsageCheckerInterface` | Host-owned boundary for financial usage checks |

`CURRENCY_PACKAGE_REFERENCE.md` owns the complete Public Runtime API inventory and stable public/runtime/behavioral contract.

## Critical Runtime Behavior

- **Exact content matching:** `language_code = NULL` is the single unlocalized content identity; a non-NULL value is an exact language identity. Reads return the exact row only; the Package performs no implicit fallback. The Host owns semantic language validation, fallback, and locale policy.
- **Ordering:** `create()` allocates `display_order` with `getNextPositionForUpdate()` inside `PdoTransactionRunner`; `reorder()` delegates to `ScopedOrderingManager::moveWithinScope`. Clamping, shifting, scope locking, and transaction/savepoint ownership stay in `maatify/php-persistence`.
- **Pagination:** management lists use `PdoPaginator`, `PageRequest`, and `PageResultDTO` from `maatify/php-persistence`; the Package owns criteria, SQL, row mapping, and visibility.
- **Financial protection:** changing `code` or a configured `decimal_places` on a financially used currency is refused with `CurrencyPrecisionLockedException`; no bound `CurrencyFinancialUsageCheckerInterface` fails closed.
- **Command and criteria validation:** `final readonly` command objects validate their own input contract in constructors (three-letter ASCII ISO 4217 code, non-blank required text, positive Host IDs, `decimalPlaces` 0..4 when supplied), management criteria reject invalid filter values, and query entry points reject non-positive IDs or blank non-null language codes. Schema length and uniqueness constraints remain the final persistence boundary.
- **Repository contracts and hydration:** repository `create()`/`createContent()` return verified generated integer identities; mutation methods return documented changed-state/deleted/missing-target booleans. Stored-row hydration validates types and ranges and raises `CurrencyHydrationException` for malformed persisted data instead of coercing or silently skipping rows.
- **Schema:** only two package-owned tables exist (`maa_currency_currencies`, `maa_currency_currency_contents`); currencies are hidden with `is_active = 0`, and currencies are never soft-deleted.

## Architecture Guarantees

- Single-capability, framework-agnostic Package: the Host wires services and PDO repositories explicitly. There are no container bindings, HTTP routes, controllers, or global state.
- Public contracts: mutations, consumer reads, management reads, dropdown/decimal reads, and the Host financial usage boundary are declared by interfaces; concrete PDO classes implement them behind those contracts.
- Explicit persistence outcomes: command repositories return verified generated identities for creation and documented changed-state/deleted/missing-target booleans for mutations; services read rows back and never infer target absence from zero changed rows alone.
- Strict hydration: DTO and dropdown/scalar reads validate stored representations and ranges, failing closed with `CurrencyHydrationException` on malformed data.
- SQL ownership: all SQL stays in `Repository/Pdo/`; services and DTOs do not depend on PDO or table shapes.
- Storage isolation: the canonical schema owns exactly two `maa_currency_` tables, defines no Host or language-table foreign keys or joins, and delegates ordering, pagination, and transaction mechanics to `maatify/php-persistence`.

## Exception and Error Propagation

Package-defined failures implement `CurrencyExceptionInterface` and extend `maatify/exceptions` families. Catch the named exception you need or the marker interface; see the Package Reference for the complete table and wrapper contract.

PDO storage failures from package repositories are wrapped in `CurrencyPersistenceException` with the original `PDOException` preserved as `previous`. A documented MySQL duplicate-key failure (`errorInfo` SQLSTATE `23000`, driver code `1062`) on the code/content unique constraints maps to `CurrencyCodeAlreadyExistsException` or `CurrencyContentAlreadyExistsException` with the original driver exception preserved as `previous`. Arbitrary `Throwable` instances are not blindly wrapped.

Malformed stored data raises `CurrencyHydrationException` (System, HTTP 500) and invalid query/criteria input raises `CurrencyInvalidArgumentException` (Validation, HTTP 400). External throwables from delegated `maatify/php-persistence` operations (`OrderingExecutionException`, `TransactionExecutionException`, `PaginationExecutionException`, and related package exceptions) and exceptions raised by the Host-provided `CurrencyFinancialUsageCheckerInterface` callback propagate unchanged; they are not package-defined exceptions and do not implement `CurrencyExceptionInterface`.

## Security and Trust Boundaries

Report vulnerabilities privately through the route in [SECURITY.md](SECURITY.md). The Package owns currency/content persistence only; the Host owns database credentials, access control, request limits, language availability, and any reporting or presentation layer.

## Schema

The canonical SQL contract is [`schema/currency.sql`](schema/currency.sql), indexed by [`schema/README.md`](schema/README.md). Apply it once to a fresh database.

## Examples

| Example | Shows |
|---|---|
| [`01-create-currency-and-content.php`](examples/01-create-currency-and-content.php) | Create a structural currency, unlocalized and localized content, exact reads, and duplicate refusal |
| [`02-management-pagination.php`](examples/02-management-pagination.php) | Typed currency/content criteria and `PageRequest`/`PageResultDTO` pagination |
| [`03-consumer-dropdown-and-decimal.php`](examples/03-consumer-dropdown-and-decimal.php) | Consumer active list, exact lookup without fallback, dropdown reads, and decimal places |
| [`04-content-lifecycle-and-ordering.php`](examples/04-content-lifecycle-and-ordering.php) | Content update/delete, reorder, and Host financial-usage protection |

Run all examples against the repository-owned disposable MySQL database with `composer verify:examples` (Docker required), or point a single example at your own fresh database with `schema/currency.sql` installed using `CURRENCY_EXAMPLE_DSN`, `CURRENCY_EXAMPLE_USER`, and `CURRENCY_EXAMPLE_PASSWORD`; see the example headers and the [Usage Guide](docs/guides/USAGE_GUIDE.md).

## Documentation

- [Usage Guide](docs/guides/USAGE_GUIDE.md) and [runnable examples](examples/)
- [Package Reference](CURRENCY_PACKAGE_REFERENCE.md) and [schema](schema/README.md)
- [Changelog](CHANGELOG.md), [Security Policy](SECURITY.md), and [Contributing Guide](CONTRIBUTING.md)
- [CI and local verification](docs/CI_VERIFICATION.md)

## Quality Status

CI verifies PHP 8.4, 8.5, and 8.6 with current compatible dependencies, PHP 8.4 with lowest supported dependencies, PHPStan level max over `src/`, `tests/`, and `examples/` with no suppressions, non-mutating PHP CS Fixer syntax/style checks (`@PER-CS3x0`), the complete maintained Unit suite, explicit whitespace verification, fail-closed Composer audit, and workflow linting. Integration tests run on PHP `8.4` and `8.6` against real MySQL `8.0.16` and `8.4` through the repository-owned disposable `compose.integration.yaml`/`scripts/with-integration-db.sh` orchestration (including concurrency verification on real MySQL), with a repeated run proving cleanup repeatability; the lowest-supported dependency graph also runs the Integration suite. The external Consumer Verification Harness installs the package into a clean Composer consumer project outside the package root, uses its production autoload and installed schema asset, and runs a public-API workflow twice against fresh disposable MySQL states.

## Development and Testing

The library does not commit `composer.lock`. Local verification commands are documented in [`docs/CI_VERIFICATION.md`](docs/CI_VERIFICATION.md) and [`CONTRIBUTING.md`](CONTRIBUTING.md):

```bash
composer validate --strict
composer analyse
composer format:check
composer test:unit
composer test:integration
composer verify:examples
COMPOSER_PHAR=/path/to/composer-2.11.3.phar composer verify:consumer
```

For full parity with CI (including pinned Composer 2.11.3 and actionlint 1.7.7 checks), run `COMPOSER_PHAR=/path/to/composer-2.11.3.phar bash scripts/verify-local.sh` after verifying the pinned phar checksum.

## License

This package is proprietary. Obtain written authorization before use by requesting a free license from [support@maatify.dev](mailto:support@maatify.dev). Include your organization name, if applicable, and an email address for the person who should receive security advisories and critical update notices. Maatify Ltd. uses those details to administer licenses and send those notices. See [LICENSE](LICENSE) for the terms.

## Author

Engineered by **Mohamed Abdulalim** ([@megyptm](https://github.com/megyptm))<br>
Backend Lead & Technical Architect<br>
[https://www.maatify.dev](https://www.maatify.dev)

---

<div align="center">

[Built with ❤️ by Maatify.dev — Unified Ecosystem for Modern PHP Libraries](https://www.maatify.dev)

</div>
