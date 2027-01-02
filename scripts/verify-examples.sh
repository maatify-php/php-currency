#!/usr/bin/env bash
#
# Smoke-execute every maintained example against the repository-owned
# disposable database supplied by scripts/with-integration-db.sh.
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

shopt -s nullglob
examples=(examples/*.php)
if [ "${#examples[@]}" -eq 0 ]; then
    echo "FAIL: no examples found under examples/" >&2
    exit 1
fi

for example in "${examples[@]}"; do
    echo "==> ${example}"
    php "$example"
done

echo "==> Example smoke verification PASSED"
