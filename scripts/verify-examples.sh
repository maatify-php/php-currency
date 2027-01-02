#!/usr/bin/env bash
#
# Smoke-execute every maintained example against the repository-owned
# disposable database supplied by scripts/with-integration-db.sh.
#
# Package tables are reset before every example so each example starts from a
# clean state and the result does not depend on execution order or prior runs.
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"

reset_package_tables() {
    php -r '
        $dsn = getenv("CURRENCY_EXAMPLE_DSN");
        $user = getenv("CURRENCY_EXAMPLE_USER");
        $password = getenv("CURRENCY_EXAMPLE_PASSWORD");
        if (!is_string($dsn) || $dsn === "" || !is_string($user) || $user === "" || !is_string($password) || $password === "") {
            fwrite(STDERR, "FAIL: example database environment is incomplete.\n");
            exit(1);
        }
        $pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("DELETE FROM `maa_currency_currency_contents`");
        $pdo->exec("DELETE FROM `maa_currency_currencies`");
    '
}

shopt -s nullglob
examples=(examples/*.php)
if [ "${#examples[@]}" -eq 0 ]; then
    echo "FAIL: no examples found under examples/" >&2
    exit 1
fi

for example in "${examples[@]}"; do
    echo "==> ${example}"
    reset_package_tables
    php "$example"
done

echo "==> Example smoke verification PASSED"
