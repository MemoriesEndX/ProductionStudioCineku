#!/usr/bin/env bash
# Only create disposable resources. Never use a caller-supplied database name.
set -euo pipefail
cd "$(dirname "$0")/.."
db="cineku_verify_${RANDOM}_$$"
pg() { docker compose exec -T postgres "$@"; }
query() { pg psql -XAt -U postgres -d "$db" -v ON_ERROR_STOP=1 -c "$1"; }
artisan() { docker compose exec -T -e DB_URL= -e DB_DATABASE="$db" -e APP_ENV=testing api php artisan "$@"; }
schema() { pg pg_dump -s -U postgres -d "$db" | sed '/^\\/d' | sha256sum; }
cleanup() {
  pg dropdb -U postgres "$db"
  if [[ -n ${engine:-} ]]; then docker stop "$engine" >/dev/null; fi
}
pg createdb -U postgres -O cineku_app "$db"
engine=''
trap cleanup EXIT
query "REVOKE ALL ON DATABASE $db FROM PUBLIC"
docker compose exec -T -e DB_URL= -e DB_DATABASE="$db" -e APP_ENV=testing api php -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($app->configurationIsCached() || Illuminate\Support\Facades\DB::scalar("select current_database()") !== getenv("DB_DATABASE")) exit(1);'
artisan migrate
fresh=$(schema)
artisan migrate:rollback
test "$(query "SELECT count(*) FROM pg_tables WHERE schemaname='public'")" = 1
artisan migrate --path=database/migrations/0001_01_01_000000_create_framework_tables.php
query "INSERT INTO users(name,email,password) VALUES ('Fixture','test@example.invalid','disabled')"
artisan migrate
before=$(schema)
test "$before" = "$fresh"
artisan migrate:rollback
test "$(query "SELECT count(*) FROM pg_tables WHERE schemaname='public'")" = 10
test "$(query "SELECT name FROM users WHERE email='test@example.invalid'")" = Fixture
artisan migrate
test "$(schema)" = "$before"
artisan db:seed
refs=$(query "SELECT string_agg(id::text,',' ORDER BY id) FROM permissions")
test -n "$refs"
artisan migrate
artisan db:seed
test "$(query "SELECT string_agg(id::text,',' ORDER BY id) FROM permissions")" = "$refs"
artisan test --filter=FoundationTest
# Separate PostgreSQL cluster with the same engine identity and no published port.
export POSTGRES_PASSWORD=$(openssl rand -hex 32)
engine=$(docker run -d --rm --network cineku_studio --name "$db" -e POSTGRES_PASSWORD postgres:17-alpine)
for i in {1..60}; do
  if docker exec "$engine" pg_isready -h 127.0.0.1 -U postgres -d postgres >/dev/null; then break; fi
  sleep 1
done
export PGPASSWORD=$(openssl rand -hex 32)
docker exec -i -e PGPASSWORD "$engine" psql -X -v ON_ERROR_STOP=1 -U postgres <<'SQL'
\getenv pass PGPASSWORD
CREATE ROLE cineku_engine_app LOGIN PASSWORD :'pass';
CREATE DATABASE cineku_engine OWNER cineku_engine_app;
SQL
docker run --rm --network cineku_studio --env-file services/production-engine/.env -e PGHOST="$db" -e PGPASSWORD \
  -v "$PWD/services/production-engine:/src:ro" -v cineku_gomod:/go/pkg/mod -v cineku_gobuild:/root/.cache/go-build \
  -w /src golang:1.26-alpine sh -ec 'go test -count=1 -v ./migrations && go run ./cmd/migrate && go run ./cmd/migrate'
