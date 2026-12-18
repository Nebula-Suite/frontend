#!/usr/bin/env bash
# Puts nebula-pro's landing page module into the Suite CI shop for one job, and takes it out again.
# Moved from Nebula-Suite/nebula-admin tests/playwright/support, which is public and names no Pro.
#
#   ci-pro-shop.sh link      back up composer files, config.php and the database, clone nebula-pro
#                            (PRO_TOKEN, PRO_REF) into nebula-src, require the module, setup:upgrade
#   ci-pro-shop.sh restore   undo link, whatever stage it reached, and prove Pro is gone
#   ci-pro-shop.sh sql Q     run one query against the shop database, tab separated, no header
#
# The backup lives in the shop, not the runner temp dir, so a job that was killed before its restore
# step leaves enough behind for the next job to restore from.
set -euo pipefail

SHOP="${NEBULA_E2E_SHOP_ROOT:?not set}"
BACKUP="$SHOP/var/ci-pro-backup"
PRO="$SHOP/nebula-src/nebula-pro"
DB_BIN=/opt/homebrew/opt/mariadb@11.8/bin
PRO_PACKAGE=nebula/module-landing-page-pro

cd "$SHOP"

DB_NAME="$(php -r 'echo (require "app/etc/env.php")["db"]["connection"]["default"]["dbname"];')"
DB_CNF="$(mktemp)"
trap 'rm -f "$DB_CNF"' EXIT
php -r '
    $c = (require "app/etc/env.php")["db"]["connection"]["default"];
    printf("[client]\nhost=%s\nuser=%s\npassword=\"%s\"\n", $c["host"], $c["username"], addcslashes($c["password"] ?? "", "\"\\"));
' > "$DB_CNF"

db() {
    "$DB_BIN/mysql" --defaults-extra-file="$DB_CNF" "$@"
}

link() {
    if [ -e "$BACKUP" ] || [ -e "$PRO" ]; then
        echo "::error::$BACKUP or $PRO already exists; restore did not run after an earlier link."
        exit 1
    fi
    mkdir -p "$BACKUP"
    cp composer.json composer.lock app/etc/config.php "$BACKUP/"
    # Written under a temporary name, so restore only replays a dump that finished.
    "$DB_BIN/mysqldump" --defaults-extra-file="$DB_CNF" --single-transaction --routines --triggers \
        "$DB_NAME" > "$BACKUP/db.sql.part"
    mv "$BACKUP/db.sql.part" "$BACKUP/db.sql"

    # bin/magento boots from the cached DI config, so it goes while it still matches the code.
    php bin/magento cache:clean config

    local auth
    auth="AUTHORIZATION: basic $(printf 'x-access-token:%s' "${PRO_TOKEN:?not set}" | base64)"
    git -c http.https://github.com/.extraheader="$auth" clone --quiet --depth 1 \
        --branch "${PRO_REF:-main}" https://github.com/Nebula-Suite/nebula-pro.git "$PRO"
    echo "nebula-pro at $(git -C "$PRO" rev-parse HEAD)"

    # The lock holds nebula/* at the version of the last full update, below what Pro requires, so
    # the nebula packages move too. Limited to nebula/* so no Magento package moves with them.
    composer require --no-interaction --no-update "$PRO_PACKAGE:@dev"
    composer update --no-interaction --no-progress 'nebula/*'
    rm -rf generated/code generated/metadata
    php bin/magento setup:upgrade --no-interaction
    php bin/magento cache:flush
    php bin/magento module:status Nebula_LandingPagePro
}

restore() {
    if [ -d "$BACKUP" ]; then
        # The cached DI config names Pro classes, and once their code is gone bin/magento cannot boot
        # to clean it, so it goes while the code still matches it. Failing here leaves the shop as
        # link left it, with the backup intact.
        php bin/magento cache:clean config || {
            echo "::error::bin/magento does not boot; nothing was restored. Restore $BACKUP by hand."
            exit 1
        }
        cp "$BACKUP/composer.json" "$BACKUP/composer.lock" .
        cp "$BACKUP/config.php" app/etc/config.php
        composer install --no-interaction --no-progress
        rm -rf "$PRO"
        # Composer leaves a link behind when the Pro package it points into is gone from the lock.
        find vendor/nebula -maxdepth 1 -type l ! -exec test -e {} \; -delete
        rm -rf generated/code generated/metadata
        if [ -f "$BACKUP/db.sql" ]; then
            # Dropped rather than overwritten: the dump has no DROP for the tables Pro created.
            db -e "DROP DATABASE \`$DB_NAME\`; CREATE DATABASE \`$DB_NAME\`;"
            db "$DB_NAME" < "$BACKUP/db.sql"
        fi
        php bin/magento setup:upgrade --no-interaction
        php bin/magento cache:flush
        cmp -s composer.lock "$BACKUP/composer.lock" || { echo "::error::composer.lock differs from the backup."; exit 1; }
        rm -rf "$BACKUP"
    fi
    rm -rf "$PRO"

    if php bin/magento module:status | grep -q 'Nebula_LandingPagePro'; then
        echo "::error::Nebula_LandingPagePro is still known to the shop after restore."
        exit 1
    fi
    if [ -e "vendor/${PRO_PACKAGE}" ] || [ -L "vendor/${PRO_PACKAGE}" ] || grep -q "\"${PRO_PACKAGE}\"" composer.lock; then
        echo "::error::$PRO_PACKAGE is still in vendor or composer.lock after restore."
        exit 1
    fi
    if find vendor/nebula -maxdepth 1 -type l -lname '*nebula-pro*' | grep -q .; then
        echo "::error::vendor/nebula still links into nebula-pro after restore."
        exit 1
    fi
    if [ -n "$(db -N "$DB_NAME" -e "SHOW TABLES LIKE 'nebula_landing_page_rule'")" ]; then
        echo "::error::Pro tables are still in the database after restore."
        exit 1
    fi
    echo "Pro is out of the shop."
}

case "${1:-}" in
    link) link ;;
    restore) restore ;;
    sql) db -N "$DB_NAME" -e "${2:?query missing}" ;;
    *) echo "usage: $0 link|restore|sql <query>" >&2; exit 2 ;;
esac
