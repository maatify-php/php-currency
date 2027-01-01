#!/usr/bin/env bash
#
# Repository-local verification entrypoint for the Governance Context Helper
# and GitHub Actions workflow syntax. This is the local equivalent of the
# `Governance Gate` required check. Fails closed on any missing tool or error.
#
# Prerequisites: PHP >= 8.0, git, actionlint (pinned to 1.7.7 in CI).

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"

HELPER=".agents/helpers/maatify-governance-context.php"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

command -v php >/dev/null 2>&1 || fail "php is not available in PATH"
command -v git >/dev/null 2>&1 || fail "git is not available in PATH"
command -v actionlint >/dev/null 2>&1 || fail "actionlint is not available in PATH (pinned version in CI: 1.7.7)"

cd "${REPO_ROOT}"

[ -f "${HELPER}" ] || fail "required file is missing: ${HELPER}"

echo "==> PHP $(php -r 'echo PHP_VERSION;') | repository root: ${REPO_ROOT}"

echo "==> PHP lint: ${HELPER}"
php -l "${HELPER}"

echo "==> Workflow syntax validation: .github/workflows/"
actionlint .github/workflows/*.yml

echo "==> Governance context reconciliation"
php "${HELPER}" --root="${REPO_ROOT}"

echo "==> Governance verification PASSED"
