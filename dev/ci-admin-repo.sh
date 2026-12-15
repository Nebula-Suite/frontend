#!/usr/bin/env bash
# Registers the Nebula admin modules and admin themes as path repositories on the Magento code
# tree in the current directory. The storefront stack requires nebula/module-product-label-storefront,
# which lives in this repository (src/module-nebula-product-label-storefront) and requires
# nebula/module-product-label from the admin, whose own requirements (the admin theme included)
# resolve nowhere else in CI.
#
#   dev/ci-admin-repo.sh [admin checkout]   (default: ../admin, next to the checkout)
#
# Both admin layouts are read: Nebula-Suite/nebula-admin (code/Nebula/*, design/adminhtml/Nebula/*)
# and the consolidated Nebula-Suite/admin (src/*). The admin's copy of the product label bridge, if
# the checkout still has one, is excluded so this repository's copy is the one installed.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ADMIN="$(cd "${1:-$SRC/../admin}" && pwd)"
n=0
for glob in code/Nebula design/adminhtml/Nebula src; do
  [ -d "$ADMIN/$glob" ] || continue
  n=$((n + 1))
  composer config "repositories.nebula-admin-$n" "$(php -r '
    $v = [];
    foreach (glob($argv[1] . "/composer.json") as $f) { $c = json_decode(file_get_contents($f)); $v[$c->name] = $c->version ?? "dev-main"; }
    echo json_encode(["type" => "path", "url" => $argv[1], "options" => ["symlink" => false, "versions" => $v], "exclude" => ["nebula/module-product-label-storefront"]]);
  ' "$ADMIN/$glob/*")"
done
[ "$n" -gt 0 ] || { echo "No admin packages found in $ADMIN (looked for code/Nebula, design/adminhtml/Nebula and src)" >&2; exit 1; }
