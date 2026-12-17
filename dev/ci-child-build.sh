#!/usr/bin/env bash
# Own-build child theme smoke: installs the storefront stack, copies the child theme template to
# app/design/frontend/Acme/Byo (or vendor/acme/byo), builds it with its own npm install and
# serves the shop. Fails unless every one of the five bundles is built and served by the child,
# and the pages that need them request them.
#
#   dev/ci-child-build.sh <magento root> <database name> <port> [app|vendor]
#
# Needs a code tree from `composer create-project magento/project-community-edition`, a MariaDB
# or MySQL on localhost (root/root unless DB_USER and DB_PASSWORD are set), an OpenSearch on
# localhost:9200 and Node. The database and the OpenSearch indices are dropped on exit unless KEEP=1.
set -euo pipefail

MAGENTO="$(cd "$1" && pwd)"
DB="$2"
PORT="$3"
LAYOUT="${4:-app}"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DB_USER="${DB_USER:-root}"
DB_PASSWORD="${DB_PASSWORD:-root}"
export MYSQL_PWD="$DB_PASSWORD"
INDEX_PREFIX="${DB//[^a-z0-9_]/_}"
BASE="http://127.0.0.1:${PORT}"
SERVER_PID=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
  [ "${KEEP:-0}" = 1 ] && return
  mysql -u"$DB_USER" -e "DROP DATABASE IF EXISTS \`$DB\`" || true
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
composer require --no-interaction --no-progress --ignore-platform-reqs nebula/magento2-storefront-stack

if [ "$LAYOUT" = vendor ]; then
  THEME_DIR="$MAGENTO/vendor/acme/byo"
  THEME_CODE="Acme/Byo"
else
  THEME_DIR="$MAGENTO/app/design/frontend/Acme/Byo"
  THEME_CODE="Acme/Byo"
fi
mkdir -p "$THEME_DIR"
rsync -a --exclude node_modules --exclude dist "$SRC/src/magento2-theme-storefront-child/" "$THEME_DIR/"
rm -rf "$THEME_DIR/Magento_Theme/templates/variants/header/child-fixture.json"
perl -pi -e 's#frontend/Nebula/StorefrontChild#frontend/Acme/Byo#' "$THEME_DIR/registration.php"
perl -pi -e 's#Nebula Storefront Child \(fixture\)#Acme Byo#' "$THEME_DIR/theme.xml"
if [ "$LAYOUT" = vendor ]; then
  # A vendor theme registers through its composer autoload file.
  php -r '$f = $argv[1] . "/composer.json"; $c = json_decode(file_get_contents($f), true); $c["name"] = "acme/byo"; unset($c["replace"]); file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT));' "$THEME_DIR"
  composer config repositories.acme "{\"type\":\"path\",\"url\":\"$THEME_DIR\",\"options\":{\"symlink\":true,\"versions\":{\"acme/byo\":\"1.0.0\"}}}"
  composer require --no-interaction --no-progress --ignore-platform-reqs acme/byo:1.0.0
fi

(cd "$THEME_DIR/web" && npm install --no-audit --no-fund --loglevel=error && npm run build)
for entry in core catalog customer cart orders; do
  node -e '
    const m = JSON.parse(require("fs").readFileSync(process.argv[1], "utf8"));
    if (!m["ts/" + process.argv[2] + ".ts"]) { console.error("::error::own build has no ts/" + process.argv[2] + ".ts entry"); process.exit(1); }
  ' "$THEME_DIR/web/dist/.vite/manifest.json" "$entry"
done

mysql -u"$DB_USER" -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\`"
magento setup:install \
  --base-url="$BASE/" --db-host=localhost --db-name="$DB" --db-user="$DB_USER" --db-password="$DB_PASSWORD" \
  --search-engine=opensearch --opensearch-host=localhost --opensearch-port=9200 \
  --opensearch-index-prefix="$INDEX_PREFIX" --session-save=files --backend-frontname=admin \
  --admin-firstname=ci --admin-lastname=ci --admin-email=ci@example.com --admin-user=ci \
  --admin-password='CiSmoke123!' --use-rewrites=1 --cleanup-database

magento deploy:mode:set developer --skip-compilation
THEME_ID="$(mysql -N -u"$DB_USER" "$DB" -e "SELECT theme_id FROM theme WHERE theme_path='$THEME_CODE'")"
[ -n "$THEME_ID" ] || { echo "::error::theme $THEME_CODE is not registered"; exit 1; }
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
# page path, bundle the page must request from the own build
check() {
  local path="$1" bundle="$2" code
  code="$(curl -sS -o "$MAGENTO/var/smoke-body.html" -w '%{http_code}' "$BASE/$path")"
  if [ "$code" != 200 ] || grep -qiE 'error processing your request|Exception #|Fatal error' "$MAGENTO/var/smoke-body.html"; then
    echo "::error::GET /$path returned $code or an error page"; fail=1; return
  fi
  local url
  url="$(grep -oE "https?://[^\"' ]*/frontend/Acme/Byo/[^\"' ]*/dist/${bundle}\.[A-Za-z0-9_-]+\.js" "$MAGENTO/var/smoke-body.html" | head -n 1 || true)"
  if [ -z "$url" ]; then
    echo "::error::GET /$path does not request ${bundle} from the Acme/Byo build"; fail=1; return
  fi
  code="$(curl -sS -o /dev/null -w '%{http_code}' "$url")"
  if [ "$code" != 200 ]; then
    echo "::error::${bundle} at $url returned $code"; fail=1; return
  fi
  echo "GET /$path serves ${bundle} 200"
}

check "" nft-core
check "${PATHS[0]}" nft-catalog
check "${PATHS[1]}" nft-catalog
# nft-customer, nft-cart and nft-orders load on logged-in or cart pages; each must still be served.
CORE_URL="$(grep -oE "https?://[^\"' ]*/frontend/Acme/Byo/[^\"' ]*/dist/nft-core\.[A-Za-z0-9_-]+\.js" "$MAGENTO/var/smoke-body.html" | head -n 1 || true)"
DIST_URL="${CORE_URL%/*}"
for entry in customer cart orders; do
  file="$(node -e 'const m = JSON.parse(require("fs").readFileSync(process.argv[1], "utf8")); console.log(m["ts/" + process.argv[2] + ".ts"].file)' "$THEME_DIR/web/dist/.vite/manifest.json" "$entry")"
  code="$(curl -sS -o /dev/null -w '%{http_code}' "$DIST_URL/$file")"
  if [ "$code" != 200 ]; then echo "::error::nft-${entry} at $DIST_URL/$file returned $code"; fail=1; else echo "nft-${entry} served 200"; fi
done
if ls "$MAGENTO"/var/report/* >/dev/null 2>&1; then
  echo "::error::Magento wrote error reports"; fail=1
fi
if grep -hE '\.CRITICAL: ' "$MAGENTO"/var/log/system.log "$MAGENTO"/var/log/exception.log 2>/dev/null | head -n 20 | grep .; then
  echo "::error::Magento logged critical errors"; fail=1
fi
exit "$fail"
