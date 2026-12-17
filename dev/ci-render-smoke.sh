#!/usr/bin/env bash
# Free render smoke: installs the storefront stack from this checkout into a Magento code tree,
# serves the shop with PHP's built-in server and requests the home page, a
# category page and a product page. Any non-200 or Magento error page fails the run.
#
#   dev/ci-render-smoke.sh <magento root> <database name> <port>
#
# Needs a code tree from `composer create-project magento/project-community-edition`, a
# MariaDB or MySQL on localhost (root/root unless DB_USER and DB_PASSWORD are set) and an
# OpenSearch on localhost:9200. The database and the OpenSearch indices are dropped on exit.
set -euo pipefail

MAGENTO="$(cd "$1" && pwd)"
DB="$2"
PORT="$3"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_USER="${DB_USER:-root}"
DB_PASSWORD="${DB_PASSWORD:-root}"
INDEX_PREFIX="${DB//[^a-z0-9_]/_}"
BASE="http://127.0.0.1:${PORT}"
SERVER_PID=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
  mysql -u"$DB_USER" -p"$DB_PASSWORD" -e "DROP DATABASE IF EXISTS \`$DB\`" || true
  curl -s -X DELETE "localhost:9200/${INDEX_PREFIX}_*" >/dev/null || true
}
trap cleanup EXIT

cd "$MAGENTO"
magento() { php -d memory_limit=-1 bin/magento "$@"; }
composer config minimum-stability dev
composer config prefer-stable true
composer config repositories.nebula "$(php -r '
  $v = [];
  foreach (glob($argv[1] . "/src/*/composer.json") as $f) { $c = json_decode(file_get_contents($f), true); $v[$c["name"]] = $c["version"] ?? $c["extra"]["branch-alias"]["dev-main"] ?? "1.3.x-dev"; }
  echo json_encode(["type" => "path", "url" => $argv[1] . "/src/*", "options" => ["symlink" => false, "versions" => $v]]);
' "$SRC")"
"$SRC/dev/ci-admin-repo.sh"
# Magento's dependency audit fails the require when Packagist holds a higher nebula/* version than the path repo.
composer config repositories.packagist.org '{"type":"composer","url":"https://repo.packagist.org","exclude":["nebula/*"]}'
composer require --no-interaction --no-progress --ignore-platform-reqs \
  nebula/magento2-storefront-stack

mysql -u"$DB_USER" -p"$DB_PASSWORD" -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\`"
magento setup:install \
  --base-url="$BASE/" --db-host=localhost --db-name="$DB" --db-user="$DB_USER" --db-password="$DB_PASSWORD" \
  --search-engine=opensearch --opensearch-host=localhost --opensearch-port=9200 \
  --opensearch-index-prefix="$INDEX_PREFIX" --session-save=files --backend-frontname=admin \
  --admin-firstname=ci --admin-lastname=ci --admin-email=ci@example.com --admin-user=ci \
  --admin-password='CiSmoke123!' --use-rewrites=1 --cleanup-database

magento module:status Nebula_StorefrontCore | grep -q 'is enabled'
# Only developer mode turns a missing template into an exception; the other modes log it and render 200.
magento deploy:mode:set developer --skip-compilation
THEME_ID="$(mysql -N -u"$DB_USER" -p"$DB_PASSWORD" "$DB" -e "SELECT theme_id FROM theme WHERE theme_path='Nebula/Storefront'")"
magento config:set design/theme/theme_id "$THEME_ID"

SEEDED="$(php -d memory_limit=-1 "$SRC/dev/ci-seed-render-smoke.php" "$MAGENTO")"
PATHS=()
while IFS= read -r line; do PATHS+=("$line"); done <<<"$SEEDED"
magento indexer:reindex
magento cache:flush >/dev/null

php -S "127.0.0.1:${PORT}" -t pub/ phpserver/router.php >"$MAGENTO/var/log/server.log" 2>&1 &
SERVER_PID=$!
sleep 2

fail=0
check() {
  local path="$1" code needle="${3:-}"
  code="$(curl -sS -o "$MAGENTO/var/smoke-body.html" -w '%{http_code}' "$BASE/$path")"
  if [ "$code" != 200 ] || grep -qiE 'error processing your request|Exception #|Fatal error' "$MAGENTO/var/smoke-body.html"; then
    echo "::error::${2:-GET /$path} returned $code or an error page"
    fail=1
  elif [ -n "$needle" ] && ! grep -q "$needle" "$MAGENTO/var/smoke-body.html"; then
    echo "::error::${2:-GET /$path} did not render $needle"
    fail=1
  else
    echo "${2:-GET /$path} 200"
  fi
}

check ""
check "${PATHS[0]}" "GET /${PATHS[0]} (card label)" "CI Smoke Label"
check "${PATHS[1]}"
# Every gallery layout the packages ship, each as the configured variant.
for file in "$SRC"/src/*/Magento_Theme/templates/variants/gallery/*.json \
            "$SRC"/src/*/view/frontend/templates/variants/gallery/*.json; do
  [ -f "$file" ] || continue
  variant="$(basename "$file" .json)"
  mysql -u"$DB_USER" -p"$DB_PASSWORD" "$DB" -e "REPLACE INTO core_config_data (scope, scope_id, path, value) VALUES ('default', 0, 'nebula_storefront/components/gallery_variant', '$variant')"
  magento cache:clean config full_page block_html layout >/dev/null
  check "${PATHS[1]}" "GET /${PATHS[1]} (gallery $variant)" "gallery--$variant"
done
if ls "$MAGENTO"/var/report/* >/dev/null 2>&1; then
  echo "::error::Magento wrote error reports"; fail=1
fi
if grep -hE '\.CRITICAL: ' "$MAGENTO"/var/log/system.log "$MAGENTO"/var/log/exception.log 2>/dev/null | head -n 20 | grep .; then
  echo "::error::Magento logged critical errors"; fail=1
fi
if [ "$fail" != 0 ]; then
  for log in exception.log system.log; do
    echo "::group::tail var/log/$log"
    tail -n 40 "$MAGENTO/var/log/$log" 2>/dev/null || echo "no $log"
    echo "::endgroup::"
  done
fi
exit "$fail"
