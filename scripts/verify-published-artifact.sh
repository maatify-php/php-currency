#!/usr/bin/env bash
#
# Published Artifact Verification (PAV) for an externally published exact
# version and its release-qualified SHA (CI Workflow Standard §2.6).
#
# Usage: bash scripts/verify-published-artifact.sh <exact-semver-version> <qualified-sha>
# Requires: PHP ^8.4, git, curl, unzip, and COMPOSER_PHAR pointing to pinned Composer 2.11.3.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${REPO_ROOT}"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

[ "$#" -eq 2 ] || fail "Usage: bash scripts/verify-published-artifact.sh <exact-semver-version> <qualified-sha>"
TARGET="$1"
QUALIFIED_SHA="$2"
[ -n "${TARGET}" ] || fail "Exact published SemVer version is required"
[ -n "${QUALIFIED_SHA}" ] || fail "Release-qualified SHA is required"

COMPOSER_PHAR="${COMPOSER_PHAR:-}"
EXPECTED_COMPOSER_SHA="04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec"
[ -f "${COMPOSER_PHAR}" ] || fail "COMPOSER_PHAR must point to the pinned Composer 2.11.3 phar"
if command -v shasum >/dev/null 2>&1; then
    actual_sha="$(shasum -a 256 "${COMPOSER_PHAR}" | awk '{print $1}')"
else
    actual_sha="$(sha256sum "${COMPOSER_PHAR}" | awk '{print $1}')"
fi
[ "${actual_sha}" = "${EXPECTED_COMPOSER_SHA}" ] \
    || fail "COMPOSER_PHAR checksum does not match pinned Composer 2.11.3"

php "${SCRIPT_DIR}/pav/verify-published-artifact.php" \
    "${REPO_ROOT}" \
    "${TARGET}" \
    "${QUALIFIED_SHA}" \
    "${COMPOSER_PHAR}"
