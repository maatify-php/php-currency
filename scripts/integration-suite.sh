#!/usr/bin/env bash
#
# Run the complete maintained Integration suite against the disposable MySQL
# instance provisioned by scripts/with-integration-db.sh.
#
# The suite runs twice to prove repeatability and residue-free cleanup of the
# package tables between runs.
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

for run in 1 2; do
    echo "==> Integration suite run ${run}/2"
    vendor/bin/phpunit --testsuite integration --display-all-issues --fail-on-all-issues
done

echo "==> Integration repeatability verification PASSED"
