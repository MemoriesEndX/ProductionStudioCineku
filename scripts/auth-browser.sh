#!/usr/bin/env bash
# Isolate fixtures, cookies, rate limits and mail from the running application.
set -euo pipefail
cd "$(dirname "$0")/.."
name="studioauth${RANDOM}$$"
port=${AUTH_TEST_PORT:-18081}
origin="http://127.0.0.1:$port"
pg(){ docker compose exec -T postgres "$@"; }
pg createdb -U postgres -O cineku_app "$name"
conf=$(mktemp)
containers=()
cleanup(){
 for container in "${containers[@]}"; do docker stop -t 2 "$container" >/dev/null || true; done
 unlink "$conf"
 pg dropdb -U postgres "$name"
}
trap cleanup EXIT
pg psql -X -v ON_ERROR_STOP=1 -U postgres -c "REVOKE ALL ON DATABASE $name FROM PUBLIC"
containers+=("$(docker run --rm -d --network cineku_studio --name "$name-mail" -e MP_QUIET=true axllent/mailpit:v1.27)")
containers+=("$(docker compose run -d --rm --no-deps --name "$name" -e PHP_CLI_SERVER_WORKERS=4 -e DB_DATABASE="$name" -e DB_URL= -e CACHE_PREFIX="$name" -e REDIS_PREFIX="$name" -e SESSION_COOKIE="$name" -e APP_URL="$origin" -e SANCTUM_STATEFUL_DOMAINS="127.0.0.1:$port" -e MAIL_MAILER=smtp -e MAIL_HOST="$name-mail" -e MAIL_PORT=1025 api)")
docker exec "$name" php -r '
require "vendor/autoload.php";
$app=require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if ($app->configurationIsCached() || Illuminate\Support\Facades\DB::scalar("select current_database()") !== getenv("DB_DATABASE") || config("session.driver")!=="redis" || config("mail.mailers.smtp.host")!==getenv("MAIL_HOST")) exit(1);'
docker exec "$name" php artisan migrate --no-interaction --seed
sed "s/api:8000/$name:8000/g" infrastructure/nginx/default.conf >"$conf"
containers+=("$(docker run --rm -d --network cineku_studio -p "127.0.0.1:$port:8080" -v "$conf:/etc/nginx/conf.d/default.conf:ro,Z" nginx:1.28-alpine)")
for i in {1..30}; do if curl -sf "$origin/api/v1/health" >/dev/null; then break; fi; sleep 1; done
cd apps/web
if [ "$#" -eq 0 ]; then
 specs=(auth.spec.ts phase4-shell.spec.ts a11y-responsive.spec.ts phase5-projects.spec.ts phase6-crew.spec.ts phase7-tasks.spec.ts phase8-scheduling.spec.ts phase9-screenplay-breakdown.spec.ts phase10-shooting-management.spec.ts phase11-budgeting-expenses.spec.ts phase12-postproduction.spec.ts phase13-digital-assets.spec.ts)
else
 specs=("$@")
fi
GATEWAY_URL="$origin" TEST_MAIL_HOST="$name-mail" npm run e2e -- "${specs[@]}"
