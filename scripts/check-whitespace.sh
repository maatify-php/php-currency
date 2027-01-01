#!/usr/bin/env bash
#
# Explicit whitespace integrity verification (CI_WORKFLOW_STANDARD §8).
# Checks the committed comparison range (when a base ref is supplied) plus all
# tracked text files for trailing whitespace and conflict markers.
#
# Usage: bash scripts/check-whitespace.sh [base-ref]

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${REPO_ROOT}"

BASE_REF="${1:-}"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

if [ -n "${BASE_REF}" ]; then
    git rev-parse --verify "${BASE_REF}^{commit}" >/dev/null 2>&1 \
        || fail "comparison base ref is unavailable: ${BASE_REF}"
    echo "==> git diff --check ${BASE_REF}...HEAD"
    git diff --check "${BASE_REF}...HEAD" || fail "whitespace defects in committed diff against ${BASE_REF}"
else
    echo "==> git diff --check"
    git diff --check || fail "whitespace defects in working tree diff"
fi

echo "==> trailing whitespace in tracked text files"
if git grep -nI -E '[[:blank:]]+$' -- .; then
    fail "trailing whitespace found in tracked text files"
fi

echo "==> conflict markers in tracked text files"
if git grep -nI -E '^(<<<<<<< |=======$|>>>>>>> )' -- .; then
    fail "conflict markers found in tracked text files"
fi

echo "==> Whitespace verification PASSED"
