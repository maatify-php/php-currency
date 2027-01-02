#!/usr/bin/env bash
#
# Single clean-state Consumer Verification Harness run. Executed by
# scripts/verify-consumer.sh inside a fresh disposable database supplied by
# scripts/with-integration-db.sh.
set -Eeuo pipefail

script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
root="$(cd "${script_dir}/../.." && pwd)"

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

for tool in php mktemp; do
    command -v "${tool}" >/dev/null 2>&1 || fail "${tool} is not available in PATH"
done

composer_phar="${COMPOSER_PHAR:-}"
[ -f "${composer_phar}" ] || fail "COMPOSER_PHAR must point to Composer 2.11.3 phar"

for name in CURRENCY_INTEGRATION_DB_DSN CURRENCY_INTEGRATION_DB_USER CURRENCY_INTEGRATION_DB_PASSWORD; do
    [ -n "${!name:-}" ] || fail "${name} is required; run through scripts/verify-consumer.sh"
done

consumer_dir="$(mktemp -d "${TMPDIR:-/tmp}/maatify-currency-cvh-XXXXXX")"
cleanup() {
    rm -rf "${consumer_dir}"
}
trap cleanup EXIT

CONSUMER_DIR="${consumer_dir}" ARTIFACT_PATH="${root}" php -r '
$dir = getenv("CONSUMER_DIR");
$artifact = getenv("ARTIFACT_PATH");
if (!is_string($dir) || !is_string($artifact)) {
    fwrite(STDERR, "Missing consumer build environment.\n");
    exit(1);
}
$manifest = [
    "name" => "maatify/php-currency-consumer-harness",
    "description" => "Disposable external consumer root for maatify/php-currency CVH",
    "type" => "project",
    "require" => [
        "maatify/php-currency" => "*@dev",
    ],
    "repositories" => [
        [
            "type" => "path",
            "url" => $artifact,
            "options" => [
                "symlink" => false,
            ],
        ],
    ],
    "minimum-stability" => "dev",
    "prefer-stable" => true,
    "config" => [
        "allow-plugins" => false,
        "sort-packages" => true,
    ],
];
file_put_contents(
    $dir . "/composer.json",
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL,
);
'

cp "${root}/tests/Consumer/consumer-workflow.php" "${consumer_dir}/consumer-workflow.php"

echo "==> Resolving and installing maatify/php-currency into clean consumer root"
(
    cd "${consumer_dir}"
    COMPOSER_HOME="${consumer_dir}/.composer-home" \
    COMPOSER_CACHE_DIR="${consumer_dir}/.composer-cache" \
    php "${composer_phar}" update --no-interaction --prefer-dist --no-progress --no-dev
)

[ -f "${consumer_dir}/vendor/autoload.php" ] || fail "Composer production autoloader was not generated"
[ -f "${consumer_dir}/vendor/maatify/php-currency/schema/currency.sql" ] || fail "Installed artifact is missing schema/currency.sql"

echo "==> Running external consumer workflow against installed artifact"
CURRENCY_CONSUMER_DB_DSN="${CURRENCY_INTEGRATION_DB_DSN}" \
CURRENCY_CONSUMER_DB_USER="${CURRENCY_INTEGRATION_DB_USER}" \
CURRENCY_CONSUMER_DB_PASSWORD="${CURRENCY_INTEGRATION_DB_PASSWORD}" \
php "${consumer_dir}/consumer-workflow.php"
