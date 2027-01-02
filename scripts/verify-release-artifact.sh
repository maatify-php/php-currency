#!/usr/bin/env bash
#
# Release Artifact Verification (RAV) for an exact target and candidate SHA
# (CI Workflow Standard §2.5). Mechanical checks cover the A components of
# Library Presentation §20.2 and both distribution archives; the Lead records
# semantic acceptance for the B components in the retained work record.
#
# Usage: bash scripts/verify-release-artifact.sh <exact-semver-target> <candidate-sha>
# Requires: PHP ^8.4, git, tar, and COMPOSER_PHAR pointing to pinned Composer 2.11.3.

set -Eeuo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${REPO_ROOT}"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

[ "$#" -eq 2 ] || fail "Usage: bash scripts/verify-release-artifact.sh <exact-semver-target> <candidate-sha>"
TARGET="$1"
CANDIDATE_SHA="$2"
[ -n "${TARGET}" ] || fail "Exact SemVer release target is required"
[ -n "${CANDIDATE_SHA}" ] || fail "Candidate release SHA is required"

unset GIT_DIR GIT_WORK_TREE GIT_COMMON_DIR GIT_INDEX_FILE
unset GIT_OBJECT_DIRECTORY GIT_ALTERNATE_OBJECT_DIRECTORIES GIT_NAMESPACE GIT_REPLACE_REF_BASE
export GIT_NO_REPLACE_OBJECTS=1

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

php "${SCRIPT_DIR}/rav/verify-release-artifact.php" \
    "${REPO_ROOT}" \
    "${TARGET}" \
    "${CANDIDATE_SHA}" \
    "${COMPOSER_PHAR}"
