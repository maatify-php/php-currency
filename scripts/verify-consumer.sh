#!/usr/bin/env bash
#
# Consumer Verification Harness entrypoint (TESTING_STANDARD §3.4,
# CI_WORKFLOW_STANDARD §2.2).
#
# Runs the external consumer workflow twice, each time with a fresh disposable
# MySQL instance, a fresh Composer consumer root outside the Package root, and
# a clean Composer installation of the Package artifact as a dependency.
#
# Required: Docker, Docker Compose plugin, openssl, PHP (^8.4), and the pinned
# Composer phar via COMPOSER_PHAR (see docs/CI_VERIFICATION.md).
set -Eeuo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "${script_dir}/.." && pwd)"

composer_phar="${COMPOSER_PHAR:-}"
if [ ! -f "${composer_phar}" ]; then
    echo "FAIL: COMPOSER_PHAR must point to Composer 2.11.3 phar" >&2
    exit 1
fi
COMPOSER_PHAR="$(cd "$(dirname "${composer_phar}")" && pwd)/$(basename "${composer_phar}")"
export COMPOSER_PHAR

for run in 1 2; do
    echo "==> Consumer Verification Harness run ${run}/2"
    bash "${root}/scripts/with-integration-db.sh" bash "${root}/scripts/cvh/run-consumer.sh"
done

echo "==> Consumer Verification Harness PASSED"
