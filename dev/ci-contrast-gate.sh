#!/usr/bin/env bash
# Rendered contrast gate: installs the packages in this checkout plus the demo skins from a
# nebula-demos checkout into a Magento code tree, seeds one category and one product, serves the
# shop with PHP's built-in server and runs tests/cross-skin/contrast.spec.ts against it.
#
#   dev/ci-contrast-gate.sh <magento root> <nebula-demos checkout> <database name> <port>
#
# Only the skin packages come from nebula-demos (they require nft-core and nothing else), so the
# run needs no seed engine, Nebula Admin or media archive. The Track campaign home pages
# (track-home-black-friday, track-home-christmas) are Nebula Content builder trees that only the
# private Nebula CMS module renders, so CI leaves them out (STOREFRONT_CONTRAST_CAMPAIGNS is empty on
# purpose). Measure them on a seeded shop: STOREFRONT_CONTRAST_SKINS=track
# STOREFRONT_CONTRAST_CAMPAIGNS=track-christmas:track-home-christmas,track-black-friday:track-home-black-friday
#
# Needs a code tree from `composer create-project magento/project-community-edition`, a MariaDB
# or MySQL on localhost (root/root unless DB_USER and DB_PASSWORD are set), an OpenSearch on
# localhost:9200, and `npm ci` done in the theme's web/ directory. The database and the
# OpenSearch indices are dropped on exit.
set -euo pipefail

MAGENTO="$(cd "$1" && pwd)"
DEMOS="$(cd "$2" && pwd)"
DB="$3"
PORT="$4"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB="$SRC/src/magento2-theme-storefront/web"
DB_USER="${DB_USER:-root}"
DB_PASSWORD="${DB_PASSWORD:-root}"
INDEX_PREFIX="${DB//[^a-z0-9_]/_}"
BASE="http://127.0.0.1:${PORT}"
# Every skin package in the demos checkout, so a new one is installed and measured without an edit here.
SKIN_PACKAGES=()
SKIN_GLOBS=("$DEMOS/packages/storefront-skin-*")
shopt -s nullglob
SKIN_MANIFESTS=("$DEMOS"/packages/storefront-skin-*/view/frontend/skins/*.json)
for manifest in "$DEMOS"/packages/storefront-skin-*/composer.json; do
  SKIN_PACKAGES+=("$(php -r 'echo json_decode(file_get_contents($argv[1]))->name;' "$manifest")")
done
shopt -u nullglob
[ "${#SKIN_PACKAGES[@]}" -gt 0 ] || { echo "No storefront-skin-* package in $DEMOS/packages" >&2; exit 1; }
SERVER_PID=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
  mysql -u"$DB_USER" -p"$DB_PASSWORD" -e "DROP DATABASE IF EXISTS \`$DB\`" || true
  curl -s -X DELETE "localhost:9200/${INDEX_PREFIX}_*" >/dev/null || true
}
trap cleanup EXIT

# A path repository whose packages resolve as their own version or dev-main alias (1.3.x-dev when they
# declare neither), so untagged checkouts install.
path_repo() {
  php -r '
    $v = [];
    foreach (glob($argv[1] . "/composer.json") as $f) { $c = json_decode(file_get_contents($f), true); $v[$c["name"]] = $c["version"] ?? $c["extra"]["branch-alias"]["dev-main"] ?? "1.3.x-dev"; }
    echo json_encode(["type" => "path", "url" => $argv[1], "options" => ["symlink" => false, "versions" => $v]]);
  ' "$1"
}

cd "$MAGENTO"
magento() { php -d memory_limit=-1 bin/magento "$@"; }
composer config minimum-stability dev
composer config prefer-stable true
composer config repositories.nebula "$(path_repo "$SRC/src/*")"
for i in "${!SKIN_GLOBS[@]}"; do
  composer config "repositories.nebula-demos-$i" "$(path_repo "${SKIN_GLOBS[$i]}")"
done
"$SRC/dev/ci-admin-repo.sh"
# Magento's dependency audit fails the require when Packagist holds a higher nebula/* version than the path repo.
composer config repositories.packagist.org '{"type":"composer","url":"https://repo.packagist.org","exclude":["nebula/*"]}'
composer require --no-interaction --no-progress --ignore-platform-reqs \
  nebula/magento2-storefront-stack "${SKIN_PACKAGES[@]}"

mysql -u"$DB_USER" -p"$DB_PASSWORD" -e "DROP DATABASE IF EXISTS \`$DB\`; CREATE DATABASE \`$DB\`"
magento setup:install \
  --base-url="$BASE/" --db-host=localhost --db-name="$DB" --db-user="$DB_USER" --db-password="$DB_PASSWORD" \
  --search-engine=opensearch --opensearch-host=localhost --opensearch-port=9200 \
  --opensearch-index-prefix="$INDEX_PREFIX" --session-save=files --backend-frontname=admin \
  --admin-firstname=ci --admin-lastname=ci --admin-email=ci@example.com --admin-user=ci \
  --admin-password='CiContrast123!' --use-rewrites=1 --cleanup-database

magento deploy:mode:set developer --skip-compilation
THEME_ID="$(mysql -N -u"$DB_USER" -p"$DB_PASSWORD" "$DB" -e "SELECT theme_id FROM theme WHERE theme_path='Nebula/Storefront'")"
magento config:set design/theme/theme_id "$THEME_ID"
CATEGORY="$(php -d memory_limit=-1 "$SRC/dev/ci-seed-render-smoke.php" "$MAGENTO" | sed -n 1p)"
magento indexer:reindex

# The spec measures the skins the registry reports. A package whose manifest does not register
# would drop out of the matrix silently, so every shipped base manifest must be registered.
php -d memory_limit=-1 -r '
  require "app/bootstrap.php";
  $om = Magento\Framework\App\Bootstrap::create(BP, $_SERVER)->getObjectManager();
  $om->get(Magento\Framework\App\State::class)->setAreaCode("frontend");
  $registered = $om->get(Nebula\StorefrontCore\Model\Skin\Registry::class)->keys();
  $missing = [];
  foreach (array_slice($argv, 1) as $file) {
    $manifest = json_decode(file_get_contents($file), true);
    if (($manifest["kind"] ?? "base") !== "seasonal" && !in_array($manifest["key"], $registered, true)) {
      $missing[] = $manifest["key"] . " (" . $file . ")";
    }
  }
  if ($missing) { fwrite(STDERR, "Skins shipped but not registered: " . implode(", ", $missing) . "\n"); exit(1); }
  echo "Skins registered: ", implode(", ", $registered), "\n";
' "${SKIN_MANIFESTS[@]}"
magento cache:flush >/dev/null

php -S "127.0.0.1:${PORT}" -t pub/ phpserver/router.php >"$MAGENTO/var/log/server.log" 2>&1 &
SERVER_PID=$!
sleep 2

# The spec calls bin/magento itself, and the runner's php.ini caps memory at 128M.
mkdir -p "$MAGENTO/var/ci-php"
echo 'memory_limit=-1' >"$MAGENTO/var/ci-php/memory.ini"

cd "$WEB"
PHP_INI_SCAN_DIR=":$MAGENTO/var/ci-php" MAGENTO_ROOT="$MAGENTO" STOREFRONT_BASE_URL="$BASE" STOREFRONT_CONTRAST_CAMPAIGNS="" STOREFRONT_CONTRAST_CATEGORY="/$CATEGORY" \
  npx playwright test --config playwright.cross-skin.config.ts contrast
