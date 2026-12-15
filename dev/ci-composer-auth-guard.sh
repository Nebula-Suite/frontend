#!/usr/bin/env bash
# Fails when the runner account's global Composer auth.json holds a GitHub App token (ghs_).
# The file is read directly: with a dotted token in it, `composer config -g` cannot load.
#
#   ci-composer-auth-guard.sh <step name>   the name only labels the error
set -uo pipefail

AUTH_FILE="${COMPOSER_HOME:-$HOME/.composer}/auth.json"
[ -f "$AUTH_FILE" ] || exit 0
grep -q 'ghs_' "$AUTH_FILE" || exit 0

# Scrubbed so the next job does not inherit it; the failure still names the step that left it.
cp "$AUTH_FILE" "$AUTH_FILE.poisoned"
php -r '
    $f = $argv[1];
    $j = json_decode(file_get_contents($f), true) ?: [];
    foreach (["github-oauth", "http-basic", "bearer"] as $k) {
        foreach ($j[$k] ?? [] as $host => $v) {
            if (str_contains(json_encode($v), "ghs_")) { unset($j[$k][$host]); }
        }
        if (isset($j[$k]) && $j[$k] === []) { unset($j[$k]); }
    }
    file_put_contents($f, json_encode($j ?: new stdClass, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
' "$AUTH_FILE"
rm -f "$AUTH_FILE.poisoned"
echo "::error::$AUTH_FILE held a ghs_ token after: ${1:-the job}. It has been removed."
exit 1
