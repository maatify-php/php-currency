# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/).

`1.0.0-rc.1` is the first published Release Candidate. No Stable version has been published yet.

## [Unreleased]

### Changed

- Synchronized the live default-branch presentation after publication of `1.0.0-rc.1` (Release Candidate badges, exact published install command, security support wording, and published CHANGELOG date/release links) and added the local Published Artifact Verification command.

## [1.0.0-rc.1] - 2027-01-02

### Added

- Structural currency persistence (`maa_currency_currencies`): ISO 4217 code, symbol, minor units (`decimal_places` 0..4), activation, and display order.
- Unified currency content persistence (`maa_currency_currency_contents`) keyed by `(currency_id, language_code)` with a nullable language code; `NULL` is the single unlocalized content identity and non-NULL is an exact language identity, with a null-safe generated identity uniqueness key.
- Public service contracts: `CurrencyCommandServiceInterface`, `CurrencyQueryServiceInterface`, and `CurrencyManagementQueryServiceInterface`.
- Typed management criteria (`CurrencyListCriteriaDTO`, `CurrencyContentListCriteriaDTO`) and pagination through `maatify/php-persistence` (`PdoPaginator`, `PageRequest`, `PageResultDTO`).
- Consumer reads (`activeList`, `getById`, `getByCode`), dropdown reads (`CurrencyDropdownQueryInterface`), and decimal-places read (`CurrencyDecimalPlacesReaderInterface`).
- Host-owned financial usage boundary (`CurrencyFinancialUsageCheckerInterface`) with fail-closed restricted changes.
- Package-owned MySQL schema at `schema/currency.sql`, indexed by `schema/README.md`, plus database-free schema contract Unit tests.
- Real MySQL Integration suite under `tests/Integration/` (schema constraints, CRUD, exact content identity, financial protection, pagination, ordering, transaction rollback, repeatability) with repository-owned `compose.integration.yaml` / `scripts/with-integration-db.sh` orchestration for MySQL 8.0.16 and 8.4.
- Repository-owned schema integrity checks for content language codes, names, minor units, and internal currency/content referential links.
- Reproducible external Consumer Verification Harness (`tests/Consumer/consumer-workflow.php`, `scripts/verify-consumer.sh`, `scripts/cvh/run-consumer.sh`) that installs the package into a clean Composer consumer project outside the package root with production autoload, applies the installed artifact's schema, and runs the documented public API workflow twice against fresh disposable MySQL.
- Real MySQL concurrency Integration tests (`tests/Integration/ConcurrencyIntegrationTest.php`, `tests/Integration/concurrency-worker.php`) covering concurrent standalone creates on empty and existing scopes, concurrent reorders, and serialized concurrent updates through the locked write scope.
- Expanded failure-path and edge-case coverage across PDO repositories, services, DTOs/Criteria, schema boundaries and cascades (including trailing-space identity and `ON UPDATE CASCADE`), locked-write rollback, and ordering undone-move recurrence.
- Release Artifact Verification tooling (`scripts/verify-release-artifact.sh` and the `workflow_dispatch` Release Artifact Verification workflow) checking both `git archive` and `composer archive` against the exact candidate SHA and target, rejecting IDE/local/development artifacts (including `.idea/` and `.vscode/` metadata), and validating direct and reference-style relative links in retained Markdown documents and `llms.txt`.
- Pinned CI quality gates (`CI Gate` and `Governance Gate`): PHP 8.4/8.5/8.6 compatibility matrix, lowest-supported dependencies on PHP 8.4 including the Integration suite, Integration on PHP 8.4/8.6 with MySQL 8.0.16/8.4, fail-closed Composer audit, PHPStan level max over `src/`, `tests/`, and `examples/`, PHP CS Fixer `@PER-CS3x0` dry-run, fail-closed Consumer Verification Harness gate, and workflow linting.

### Changed

- Adopted the Maatify Proprietary License with written authorization available free of charge through `support@maatify.dev`.
- Canonicalized source placement to `Repository/` contracts and `Repository/Pdo/` implementations, with service contracts in `Service/`.
- Removed the runtime dependency on `maatify/php-language-core`; language identity is Host-owned and the Package performs no implicit language fallback.
- Updated the canonical Package Reference at `CURRENCY_PACKAGE_REFERENCE.md` and added the presentation files, Usage Guide, examples, and `llms.txt`.
- Example smoke execution resets the package tables before each example so every example starts from a clean state and the result is independent of execution order or prior runs.
- Aligned durable repository documentation with Documentation Lifecycle §2.1 (English `docs/CI_VERIFICATION.md`, `AGENTS.md`, `STANDARDS_MANIFEST.md`, and `docs/decisions/DECISIONS_INDEX.md`) and completed README section architecture (`Architecture Guarantees` and `Exception and Error Propagation`) per Library Presentation §10.
- Made all Command objects `final readonly` self-validating value objects per Package Building §8: constructors validate three-letter ASCII ISO 4217 codes, non-blank required text, positive Host IDs, and `decimalPlaces` 0..4 (or null where allowed); removed duplicate decimal validation from `CurrencyCommandService` and documented the database boundary for lengths and uniqueness.
- Aligned the Composer package identity with Composer Package Standard §7.1 (`maatify/php-currency`), added `.gitattributes` archive exclusions for repository-governance/development tooling assets per §26, and extended CI/local syntax validation to the root PHP tool configuration per CI Workflow §8.
- Aligned Command Repository return contracts with Package Building §10: `create()`/`createContent()` return verified generated integer identities with `lastInsertId()` range/row verification; `update()`/`updateStatus()`/`updateContent()` return documented changed-state booleans; `deleteContent()` returns whether a row was deleted; services read rows back and never infer absence from zero changed rows.
- Added strict stored-row hydration across DTOs, dropdown reads, decimal-places reads, and aggregate reads: malformed or out-of-range stored values raise `CurrencyHydrationException` instead of coercing, truncating, or silently skipping rows.
- Added constructor validation to management Criteria DTOs and positive-ID/blank-language validation to query service entry points, plus positive-ID validation for `reorder()`.

### Fixed

- Content identity now distinguishes `NULL` language from every non-NULL language using a collation-equivalent generated identity digest.
- Ordering creation and reorder operations delegate to `maatify/php-persistence`; the command repository returns `bool` for reorder and no longer relies on a local shifting implementation.
- Standalone currency creation uses bounded persistence deadlock replay (up to 3 MySQL deadlocks) and maps residual PDO failures to `CurrencyPersistenceException` with the original exception preserved, including when a caller-owned transaction is joined without replay.
- Fixed dropdown hydration to preserve stored text values and stop silently dropping malformed rows; scalar decimal/display-order reads reject malformed stored values as hydration failures.
- Hardened the exception contract per Package Building §7: all PDO storage failures across repositories are wrapped consistently as `CurrencyPersistenceException` preserving the original `PDOException`, duplicate-key classification uses MySQL `errorInfo` SQLSTATE `23000` plus driver code `1062` with the original exception preserved as `previous` on conflict exceptions, and arbitrary `Throwable` instances are no longer blindly wrapped; shared `maatify/php-persistence` exceptions and Host callback throwables propagate unchanged and are documented as external throwables.

### Security

- Dependency policy is fail-closed in `composer.json` (`advisories`, `malware`, `abandoned`) and verified by CI with Composer 2.11.3.

[Unreleased]: https://github.com/maatify-php/php-currency/compare/v1.0.0-rc.1...HEAD
[1.0.0-rc.1]: https://github.com/maatify-php/php-currency/releases/tag/v1.0.0-rc.1
