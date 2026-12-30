#!/usr/bin/env bash
# The SEO checks that need a Magento root, on the shop Nebula-Suite/sample-data's dev-tools/ci-install.sh
# leaves behind (its `baseline` and `install` steps): the unit tests phpunit.xml.dist excludes, and
# the Playwright specs that run against any catalog.
#
#   dev/ci-magento-root.sh <shop root> <admin checkout> <port>
#
# The install has rewrites off, a base URL that does not resolve and two-step login on. This turns
# rewrites on, serves the shop on 127.0.0.1:<port> with PHP's built-in server and seeds a second
# store view and the admin's two-step secret through dev/ci-seed.php. Specs that name the De Gouw
# or Garnica fixtures stay manual.
set -euo pipefail

SHOP="$(cd "$1" && pwd)"
ADMIN="$(cd "$2" && pwd)"
PORT="$3"
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BASE="http://127.0.0.1:${PORT}"
SPECS=(precedence sitemap-hreflang robots-meta-defaults)
UNIT=(
  Controller/IndexTest.php
  RichSnippets/Model/DataProvider/SettingsFormProviderTest.php
  RichSnippets/Model/Reviews/NativeReviewSourceTest.php
  SitemapRobots/Plugin/Cms/AddRobotsToPageFormTest.php
  Setup/Patch/Data/RenameRobotsSourceModelTest.php
)
SERVER_PID=""

cleanup() {
  [ -n "$SERVER_PID" ] && kill "$SERVER_PID" 2>/dev/null || true
}
trap cleanup EXIT

cd "$SHOP"
magento() { php -d memory_limit=-1 bin/magento --no-interaction "$@"; }

# nebula/sample no longer requires nebula/module-seo, so the shop has it only when this step adds it
# from the path repository ci-install.sh registered for this checkout.
echo "::group::Install nebula/module-seo"
composer require --no-plugins 'nebula/module-seo:^1.0' --no-interaction --no-progress --ignore-platform-reqs
if [ ! -f vendor/nebula/module-seo/registration.php ]; then
  echo "::error::vendor/nebula/module-seo is missing after composer require; the SEO tests would find nothing to run"
  exit 1
fi
magento setup:upgrade
echo "::endgroup::"

# The sample's composer require installs the shop's locked require-dev, PHPUnit 12 included. Its
# Allure extension reads a config path relative to dev/tests/unit, hence the cd.
echo "::group::phpunit (Magento root)"
TESTS="$SHOP/vendor/nebula/module-seo/code/Nebula/Seo/Test/Unit"
(cd dev/tests/unit && php -d memory_limit=-1 "$SHOP/vendor/bin/phpunit" --fail-on-warning --fail-on-risky "${UNIT[@]/#/$TESTS/}")
echo "::endgroup::"

echo "::group::Serve the shop on $BASE"
TOTP="$(php -r 'foreach (range(1, 32) as $_) { echo "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567"[random_int(0, 31)]; }')"
timeout 300 php -d memory_limit=-1 bin/magento --no-interaction config:set web/seo/use_rewrites 1
SEED="$(timeout 300 php -d memory_limit=-1 "$SRC/dev/ci-seed.php" "$SHOP" "$BASE" ciadmin "$TOTP" | tail -1)"
echo "$SEED"
seed() { php -r 'echo json_decode($argv[1], true)[$argv[2]];' "$SEED" "$1"; }
DEFAULT_ID="$(seed defaultStoreId)"
NL_ID="$(seed nlStoreId)"
read -r SITEMAP_DEFAULT SITEMAP_NL <<<"$(php -r 'echo implode(" ", json_decode($argv[1], true)["sitemapIds"]);' "$SEED")"
PRODUCT="$(seed product)"
CATEGORY="$(seed category)"
CMS="$(seed cms)"
magento indexer:reindex
magento cache:flush >/dev/null
# Magento's router serves media and static files only, so a generated sitemap would reach index.php.
cat >"$SHOP/var/ci-router.php" <<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/[\w.-]+\.xml$#', $path) && is_file(dirname(__DIR__) . '/pub' . $path)) {
    return false;
}
return require dirname(__DIR__) . '/phpserver/router.php';
PHP
php -S "127.0.0.1:${PORT}" -t pub/ var/ci-router.php >"$SHOP/var/log/server.log" 2>&1 &
SERVER_PID=$!
for _ in $(seq 30); do curl -sf -o /dev/null "$BASE/default/" && break; sleep 1; done
curl -sf -o /dev/null "$BASE/default/" || { echo "::error::$BASE/default/ does not answer"; tail -20 "$SHOP/var/log/server.log"; exit 1; }
echo "::endgroup::"

echo "::group::Playwright"
# Inside the shop root, because the suite's PHP fixtures look for app/etc/env.php above themselves.
SUITE="$SHOP/var/seo-playwright"
rm -rf "$SUITE"
rsync -a --exclude node_modules --exclude test-results "$ADMIN/tests/playwright/" "$SUITE/"
cd "$SUITE"
for spec in "${SPECS[@]}"; do cp "$SRC/tests/playwright/$spec.spec.ts" specs/; done
npm ci --no-audit --no-fund
npx playwright install chromium
D="$BASE/default"
N="$BASE/nl"
CI=1 BASE_URL="$D" ADMIN_URL="$BASE/admin" ADMIN_USER=ciadmin ADMIN_PASSWORD='Ci-Pass-12345!' ADMIN_TOTP_SECRET="$TOTP" \
  PRECEDENCE_PAGES="home:|cms:$CMS|category:$CATEGORY|product:$PRODUCT" \
  SITEMAP_HREFLANG_STORES="$SITEMAP_DEFAULT|$BASE/sitemap.xml|$D/,$SITEMAP_NL|$BASE/sitemap_nl.xml|$N/" \
  SITEMAP_HREFLANG_PAGES="$PRODUCT,$CATEGORY" \
  ROBOTS_META_STORES="$DEFAULT_ID|$D|$CMS|$CATEGORY|$PRODUCT;$NL_ID|$N|$CMS|$CATEGORY|$PRODUCT" \
  npx playwright test "${SPECS[@]/%/.spec.ts}" --project=chromium --workers=1
echo "::endgroup::"
