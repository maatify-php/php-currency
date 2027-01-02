#!/usr/bin/env bash
#
# Local parity entrypoint for the complete CI verification contract
# (CI_WORKFLOW_STANDARD §2.1). Every gate documented in docs/CI_VERIFICATION.md
# is invoked here with the same fail-closed semantics as GitHub Actions.
#
# Required: PHP (^8.4), Composer 2.11.3 phar via COMPOSER_PHAR, git, actionlint 1.7.7.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${REPO_ROOT}"

# Reusable libraries do not track composer.lock; emulate the clean CI checkout
# before validating and resolving dependencies.
rm -f "${REPO_ROOT}/composer.lock"

COMPOSER_PHAR="${COMPOSER_PHAR:-}"
EXPECTED_COMPOSER_SHA="04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

command -v php >/dev/null 2>&1 || fail "php is not available in PATH"
command -v git >/dev/null 2>&1 || fail "git is not available in PATH"
command -v actionlint >/dev/null 2>&1 || fail "actionlint is not available in PATH (CI pins 1.7.7)"
[ -f "${COMPOSER_PHAR}" ] || fail "COMPOSER_PHAR must point to Composer 2.11.3 phar"
if command -v shasum >/dev/null 2>&1; then
    actual_sha="$(shasum -a 256 "${COMPOSER_PHAR}" | awk '{print $1}')"
else
    actual_sha="$(sha256sum "${COMPOSER_PHAR}" | awk '{print $1}')"
fi
[ "${actual_sha}" = "${EXPECTED_COMPOSER_SHA}" ] \
    || fail "COMPOSER_PHAR checksum does not match pinned Composer 2.11.3"

COMPOSER_PHAR="$(cd "$(dirname "${COMPOSER_PHAR}")" && pwd)/$(basename "${COMPOSER_PHAR}")"
export COMPOSER_PHAR
composer_phar() { php "${COMPOSER_PHAR}" "$@"; }

COMPOSER_JSON="${REPO_ROOT}/composer.json"
COMPOSER_JSON_BACKUP="$(mktemp)"
cp "${COMPOSER_JSON}" "${COMPOSER_JSON_BACKUP}"
restore_composer_json() {
    if [ -f "${COMPOSER_JSON_BACKUP}" ]; then
        cp "${COMPOSER_JSON_BACKUP}" "${COMPOSER_JSON}"
        rm -f "${COMPOSER_JSON_BACKUP}"
    fi
}
trap restore_composer_json EXIT

echo "==> PHP interpreter verification (§7.1)"
php scripts/check-interpreter.php "$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')" --require-stable

echo "==> Composer technical boundary check (§7.1)"
php scripts/check-php-constraint.php

echo "==> Composer validate --strict (§5)"
composer_phar validate --strict

echo "==> Dependency resolution on actual PHP platform (§5, §6, §23.3)"
composer_phar config --unset platform.php
composer_phar update --no-interaction --prefer-dist --no-progress

echo "==> Composer platform requirements (§5, §7.1)"
composer_phar check-platform-reqs
restore_composer_json

echo "==> PHP syntax validation (§8)"
find src tests scripts examples -type f -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null
php -l .php-cs-fixer.php > /dev/null

echo "==> PHPStan level max (§8)"
vendor/bin/phpstan analyse --no-progress

echo "==> Code style dry-run (§8)"
vendor/bin/php-cs-fixer fix --dry-run --diff

echo "==> PHPUnit Unit suite (§8)"
vendor/bin/phpunit --testsuite unit --display-all-issues --fail-on-all-issues

echo "==> Example smoke verification on disposable MySQL (§8, §10.2)"
bash scripts/with-integration-db.sh bash scripts/verify-examples.sh

echo "==> MySQL Integration suite with repeatability (§11)"
bash scripts/with-integration-db.sh bash scripts/integration-suite.sh

echo "==> External Consumer Verification Harness with clean states (§2.2, Testing §3.4)"
bash scripts/verify-consumer.sh

echo "==> Explicit whitespace verification (§8)"
bash scripts/check-whitespace.sh

echo "==> Composer dependency-policy audit (§5.1, §9)"
for weak_var in COMPOSER_NO_BLOCKING COMPOSER_NO_AUDIT; do
    [ -z "${!weak_var:-}" ] || fail "audit weakening environment variable is set: ${weak_var}"
done
[ "${COMPOSER_POLICY:-1}" != "0" ] || fail "COMPOSER_POLICY=0 is forbidden"
[ "${COMPOSER_POLICY_ADVISORIES_BLOCK:-1}" != "0" ] || fail "COMPOSER_POLICY_ADVISORIES_BLOCK=0 is forbidden"
[ "${COMPOSER_POLICY_MALWARE_BLOCK:-1}" != "0" ] || fail "COMPOSER_POLICY_MALWARE_BLOCK=0 is forbidden"
composer_phar audit --no-interaction --abandoned=fail
rm -f "${REPO_ROOT}/composer.lock"

echo "==> Governance verification (governance parity)"
bash scripts/verify-governance.sh

echo "==> Local CI parity verification PASSED"
