# Local and CI Verification — `maatify/php-currency`

This document records the repository-owned local contract equivalent to the CI
gates under `CI_WORKFLOW_STANDARD.md` (§2.1, §18): every required gate has a
local command with the same verification semantics. It supports the
[Package Reference](../CURRENCY_PACKAGE_REFERENCE.md) and does not redefine the
public runtime contract.

## Pinned versions

| Tool | Pinned version | Digest |
| --- | --- | --- |
| PHP | `^8.4` (CI matrix: `8.4`, `8.5`, `8.6`; development `platform.php` = `8.4.0`) | — |
| Composer | `2.11.3` (dependency-policy model in 2.10+) | `04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec` |
| `actionlint` | `1.7.7` | `023070a287cd8cccd71515fedc843f1985bf96c436b7effaecce67290e7e0757` |
| `php-cs-fixer` | `^3.95` (config `.php-cs-fixer.php`, preset `@PER-CS3x0`) | — |
| `actions/checkout` | `v5.0.0` | `08c6903cd8c0fde910a37f88322edcfb5dd907a8` |
| `shivammathur/setup-php` | `2.41.0` | `c91f2a269170e088f7ac26baf75b2ed61772ce8a` |

The repository does not track `composer.lock` (reusable-library policy); CI
generates a temporary lock file through `composer update` and does not commit
it.

## Full local verification (parity with all CI gates)

```bash
curl -fsSL https://getcomposer.org/download/2.11.3/composer.phar -o /tmp/composer.phar
shasum -a 256 /tmp/composer.phar   # must match the digest above
COMPOSER_PHAR=/tmp/composer.phar bash scripts/verify-local.sh
```

`scripts/verify-local.sh` runs the following in order:

1. `php scripts/check-interpreter.php ... --require-stable` — verifies the
   actually installed PHP interpreter (§7.1).
2. `php scripts/check-php-constraint.php` — deterministic, non-executing
   Composer Semver check of the `require.php` boundary (§7.1).
3. `composer validate --strict` (§5).
4. Temporarily removes `platform.php`, then runs
   `composer update --no-interaction --prefer-dist --no-progress` on the actual
   PHP platform and restores `composer.json` (§5, §6, §23.3).
5. `composer check-platform-reqs` without any platform bypass (§5, §7.1).
6. `php -l` over every package-owned PHP file under `src/`, `tests/`,
   `scripts/`, `examples/`, and the root `.php-cs-fixer.php` tool configuration
   (§8).
7. `vendor/bin/phpstan analyse --no-progress` — level max over `src/`, `tests/`,
   and `examples/`, without baseline or suppressions (§8, §21).
8. `vendor/bin/php-cs-fixer fix --dry-run --diff` — non-mutating code-style
   check using `.php-cs-fixer.php` (`@PER-CS3x0`) (§8).
9. `vendor/bin/phpunit --testsuite unit --display-all-issues --fail-on-all-issues`
   (§8) — includes the schema file contract test
   `tests/Unit/Schema/SchemaFileContractTest.php`; on platform `8.4.0` PHPUnit
   resolves `12.5.x`, and on the actual platform it resolves `13.5.x`.
10. `bash scripts/with-integration-db.sh bash scripts/verify-examples.sh` —
    executes every example on an isolated disposable MySQL database through
    `compose.integration.yaml`, applies `schema/currency.sql`, and tears down
    all resources; requires Docker (§8, §10.2).
11. `bash scripts/with-integration-db.sh bash scripts/integration-suite.sh` —
    full Integration suite on real MySQL with two consecutive runs proving
    repeatability and residue-free cleanup, and full teardown; requires Docker
    (§11).
12. `bash scripts/verify-consumer.sh` — external Consumer Verification Harness:
    creates a clean Composer consumer root outside the Package root, resolves
    and installs `maatify/php-currency` as a Composer dependency, proves production
    PSR-4 autoload, applies the installed artifact's `schema/currency.sql`, and
    runs a public-API workflow; executes twice, each time against fresh
    disposable MySQL with full teardown; requires Docker and `COMPOSER_PHAR`
    (§2.2, Testing §3.4).
13. `bash scripts/check-whitespace.sh` — `git diff --check` plus trailing
    whitespace and conflict-marker checks over tracked files (§8).
14. `composer audit --no-interaction --abandoned=fail` with fail-closed guards
    against policy-weakening environment variables (§5.1, §9).
15. `bash scripts/verify-governance.sh` — `actionlint` plus governance context
    reconciliation.

## Release Artifact Verification (exact target and candidate SHA)

Release Artifact Verification is separate from ordinary integration and the
runtime Consumer Verification Harness. It verifies the exact candidate `main`
SHA for exact target `X` after Full Applicable CI:

```bash
COMPOSER_PHAR=/path/to/composer-2.11.3.phar bash scripts/verify-release-artifact.sh 1.0.0-rc.1 <candidate-sha>
```

The command checks the mechanical `A` components for `RP-MANIFEST`, `RP-FILES`,
`RP-DIST`, and `RP-CL-STRUCT`, plus supporting target/install/SECURITY and
false-publication guards. It inspects both `git archive` and `composer archive`
for required files, prohibited governance/development/IDE/secret content
(including `.idea/`, `.vscode/`, editor/project metadata, caches, and local
artifacts), exact byte correspondence to the candidate SHA tree, and retained
relative links in Markdown documents and `llms.txt` (inline and reference-style
links, including their definitions). The `B` components (`RP-ID-TARGET`, `RP-INSTALL`, `RP-SEC-LIFECYCLE`
semantic parts, `RP-NO-FALSE-PUB`, `RP-TIME-SCOPE`, and `RP-CL-SEMANTIC`)
remain subject to Lead semantic acceptance recorded in the retained
qualification work record.

The CI-equivalent invocation is the `workflow_dispatch` workflow
`.github/workflows/release-verification.yml`; provide the exact target version
input, dispatch it at the candidate `main` commit, and it runs the same command
against that exact SHA and records target, SHA, and outcome.

## Published Artifact Verification (exact published version and qualified SHA)

After external publication, Published Artifact Verification is separate from
runtime Consumer Verification and from Release Artifact Verification:

```bash
COMPOSER_PHAR=/path/to/composer-2.11.3.phar bash scripts/verify-published-artifact.sh 1.0.0-rc.1 <qualified-sha>
```

The command reads exact-version metadata from Packagist, requires the exposed
`dist` zip artifact and matching qualified SHA, installs the exact version in a
clean external Composer root with isolated temporary `COMPOSER_HOME` and cache
using pinned Composer 2.11.3, proves the observed `installation-source` is
`dist` from Composer installed metadata, and verifies the installed package
path, required/prohibited files, links, and byte correspondence against both
the channel zipball and the release-qualified exact-SHA tree. The command
records target, qualified SHA, observed mode, dist URL/reference, and result.

## GitHub Actions gates

- `.github/workflows/governance.yml` → **`Governance Gate`** (stable name;
  checks `needs.verify.result`).
- `.github/workflows/ci.yml` → **`CI Gate`** (stable name; checks
  `php-compatibility`, `lowest-dependencies`, `integration`,
  `consumer-verification`, and `audit`).
- `.github/workflows/release-verification.yml` → **Release Artifact
  Verification** (`workflow_dispatch` exact target input; runs the local RAV
  command on the dispatched candidate SHA and records target, SHA, and result).
- `main` protection requires only these two gates, with no human review
  requirement, `enforce_admins: true`, and `strict: true`.

### Compatibility matrix

| Stage | PHP | Dependency resolution | Checks |
| --- | --- | --- | --- |
| `php-compatibility` | `8.4`, `8.5`, `8.6` | Latest compatible on the actual platform (temporarily removing `platform.php`) | interpreter + validate + boundary + platform + lint + PHPStan + code style dry-run (8.4 only) + PHPUnit + example smoke on MySQL (8.4 only) + whitespace |
| `lowest-dependencies` | `8.4` | `--prefer-lowest --prefer-stable` with `platform.php: 8.4.0` | interpreter + validate + boundary + platform + PHPStan + PHPUnit + `scripts/with-integration-db.sh` + `scripts/integration-suite.sh` |
| `integration` | `8.4`, `8.6` | PHP 8.4/8.6 with MySQL matrix: `8.0.16`, `8.4` (through `CURRENCY_INTEGRATION_DB_IMAGE`) | interpreter + validate + boundary + platform + `scripts/with-integration-db.sh` + `scripts/integration-suite.sh` (two runs for repeatability) |
| `consumer-verification` | `8.4` | PHP 8.4 with a clean Composer consumer root outside the Package root | interpreter + validate + boundary + `scripts/verify-consumer.sh` (installs the artifact as a dependency, production autoload, installed schema, public workflow twice on fresh disposable MySQL) |
| `audit` | `8.6` | Latest compatible (temporarily removing `platform.php`) | interpreter + dependency-policy audit + `actionlint` |

The shared Integration infrastructure is `compose.integration.yaml` plus
`scripts/with-integration-db.sh` (disposable isolated MySQL, temporary
credentials, dynamic loopback port, healthcheck, application of
`schema/currency.sql`, and full teardown on success and failure). It is used by
the examples (`verify-examples.sh`), Integration tests (`integration-suite.sh`
with a repeated run), and the Consumer Verification Harness
(`verify-consumer.sh` with two clean-state runs). Variables available to tests:
`CURRENCY_INTEGRATION_DB_DSN`, `CURRENCY_INTEGRATION_DB_USER`,
`CURRENCY_INTEGRATION_DB_PASSWORD`.

The Consumer Verification Harness (`scripts/verify-consumer.sh` +
`scripts/cvh/run-consumer.sh` + `tests/Consumer/consumer-workflow.php`) is an
independent external-consumer proof under `TESTING_STANDARD §3.4`: it runs the
workflow through a separate Composer consumer root with `maatify/php-currency`
installed as a dependency under production autoload only, uses
`schema/currency.sql` from the installed artifact, does not rely on
`autoload-dev`, the test namespace, or the Package repository environment, and
executes twice from clean states.
