# Contributing to maatify/php-currency

`maatify/php-currency` owns structural ISO 4217 currency persistence, exact-language currency content, management pagination, consumer/dropdown reads, and ordering integration backed by MySQL through `maatify/php-persistence`. Language availability, fallback/locale policy, database credentials, access control, and presentation/reporting remain Host responsibilities. See the [Package Reference](CURRENCY_PACKAGE_REFERENCE.md) and [active decisions](docs/decisions/DECISIONS_INDEX.md).

Contribute reproducible bug reports, documentation corrections, test coverage, or changes within the Package's approved scope. Discuss changes to architecture, public contracts, schema guarantees, or package boundaries before implementation, following the decision process in [AGENTS.md](https://github.com/maatify-php/php-currency/blob/main/AGENTS.md).

## Local verification

Install dependencies and run the maintained commands:

```bash
composer install
composer validate --strict
composer analyse
composer format:check
composer test:unit
composer test:integration
composer verify:examples
COMPOSER_PHAR=/path/to/composer-2.11.3.phar composer verify:consumer
```

`composer verify:examples` requires Docker and the Docker Compose plugin; it starts a disposable MySQL container, applies `schema/currency.sql`, runs every example, and removes containers and volumes on success and failure. `composer verify:consumer` requires Docker, the Docker Compose plugin, and the pinned Composer phar via `COMPOSER_PHAR`; it installs the package into a clean Composer consumer project outside the repository, applies the installed artifact's schema, and runs the public-API workflow twice from clean consumer states.

For full local parity with the CI gates (including the pinned Composer 2.11.3 phar and actionlint 1.7.7 checks), download the pinned tools as documented in [`docs/CI_VERIFICATION.md`](docs/CI_VERIFICATION.md) and run:

```bash
COMPOSER_PHAR=/path/to/composer-2.11.3.phar bash scripts/verify-local.sh
```

`composer format` applies the repository's `@PER-CS3x0` formatter configuration; required verification uses the non-mutating `composer format:check` (`--dry-run --diff`).

## Tests and database changes

- Cover behavior changes through the relevant public contract or service/repository entry point.
- Maintain Unit coverage for domain validation, DTOs, schema contracts, and service/repository behavior.
- PHPStan level max covers `src/`, `tests/`, and `examples/`; do not add baselines or inline suppressions merely to make checks pass.
- Changes to SQL, schema constraints, locking, ordering, or transactions require verification through the real MySQL Integration suite (`composer test:integration`; disposable MySQL `8.0.16`/`8.4` via `compose.integration.yaml` and `scripts/with-integration-db.sh`). Add Integration and concurrency coverage with the change that introduces or alters such behavior.
- Every maintained PHP example must pass syntax and static validation; runnable database examples require a fresh disposable MySQL database with `schema/currency.sql` installed.

## Pull requests

Explain the change, its scope, and the verification you ran. Include relevant tests and update any affected public contract, Package Reference, Usage Guide, example, or presentation file. Follow the repository workflow and wait for applicable required checks before requesting integration. Do not commit `composer.lock`; this reusable library validates both current and lowest compatible dependency resolutions in CI.

Send vulnerabilities through the private route in [SECURITY.md](SECURITY.md). Follow the [Code of Conduct](CODE_OF_CONDUCT.md) in project discussions.
