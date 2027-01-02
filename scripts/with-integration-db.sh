#!/usr/bin/env bash
#
# Canonical disposable database orchestration for maatify/php-currency.
#
#   scripts/with-integration-db.sh <command> [args...]
#
# validate prerequisites -> start the database -> wait for health -> apply
# schema/currency.sql -> run <command> with the run-scoped environment ->
# tear everything down (containers and volumes) on success AND failure.
#
# Examples:
#   scripts/with-integration-db.sh bash scripts/verify-examples.sh
#   scripts/with-integration-db.sh bash scripts/integration-suite.sh
#   scripts/with-integration-db.sh bash scripts/cvh/run-consumer.sh
set -Eeuo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

if [ "$#" -eq 0 ]; then
    echo "usage: $0 <command> [args...]" >&2
    exit 64
fi

for tool in docker openssl; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        echo "Missing prerequisite: $tool" >&2
        exit 69
    fi
done

if ! docker compose version >/dev/null 2>&1; then
    echo "Missing prerequisite: the Docker Compose plugin (docker compose)" >&2
    exit 69
fi

if ! docker info >/dev/null 2>&1; then
    echo "Missing prerequisite: a reachable Docker daemon" >&2
    exit 69
fi

project="${CURRENCY_INTEGRATION_COMPOSE_PROJECT:-maatify-php-currency-it-$$-$(date +%s)}"
if ! [[ "$project" =~ ^[a-z0-9][a-z0-9_-]*$ ]]; then
    echo "Invalid CURRENCY_INTEGRATION_COMPOSE_PROJECT" >&2
    exit 64
fi
if containers="$(docker ps --all --quiet --filter "label=com.docker.compose.project=$project")" && [ -n "$containers" ]; then
    echo "Cannot start disposable Compose project '$project': project already exists" >&2
    exit 70
fi

compose=(docker compose --project-name "$project" --file "$root/compose.integration.yaml")

# Temporary, non-production, run-scoped credential and database identity.
CURRENCY_INTEGRATION_DB_PASSWORD="$(openssl rand -hex 16)"
CURRENCY_INTEGRATION_DB_NAME="currency_integration"
CURRENCY_INTEGRATION_DB_USER="currency_it"
export CURRENCY_INTEGRATION_DB_PASSWORD
export CURRENCY_INTEGRATION_DB_NAME
export CURRENCY_INTEGRATION_DB_USER

teardown() {
    local status=$? cleanup_status=0
    trap - EXIT
    if [ "$status" -ne 0 ]; then
        "${compose[@]}" logs --no-color database >&2 || echo "warning: could not capture database logs" >&2
    fi
    if ! "${compose[@]}" down --volumes --remove-orphans >/dev/null; then
        cleanup_status=70
    fi
    if [ "$cleanup_status" -ne 0 ]; then
        echo "Teardown failed: disposable Compose project '$project' may still hold resources" >&2
        if [ "$status" -eq 0 ]; then
            status=$cleanup_status
        fi
    fi
    exit "$status"
}
trap teardown EXIT

"${compose[@]}" up --detach --wait >/dev/null

# Apply the package-owned schema to the fresh disposable database.
"${compose[@]}" exec -T -e MYSQL_PWD="$CURRENCY_INTEGRATION_DB_PASSWORD" database \
    mysql --user=root "$CURRENCY_INTEGRATION_DB_NAME" < "$root/schema/currency.sql"

endpoint="$("${compose[@]}" port database 3306)"
host="${endpoint%:*}"
port="${endpoint##*:}"

export CURRENCY_INTEGRATION_DB_DSN="mysql:host=${host};port=${port};dbname=${CURRENCY_INTEGRATION_DB_NAME};charset=utf8mb4"
export CURRENCY_EXAMPLE_DSN="$CURRENCY_INTEGRATION_DB_DSN"
export CURRENCY_EXAMPLE_USER="$CURRENCY_INTEGRATION_DB_USER"
export CURRENCY_EXAMPLE_PASSWORD="$CURRENCY_INTEGRATION_DB_PASSWORD"
export CURRENCY_EXAMPLE_AUTOLOAD="$root/vendor/autoload.php"

cd "$root"
"$@"
