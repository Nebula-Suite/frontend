#!/usr/bin/env bash
# Fails when shipped CSS holds a raw non-ASCII character outside a comment. A server that sends
# `content-type: text/css` without a charset makes browsers read UTF-8 as Windows-1252, so a raw
# "›" renders as "â€º". Write the CSS escape instead ("\203A"). Built CSS must be ASCII entirely.
# Usage: dev/check-css-ascii.sh   (run after the theme build so dist/ is checked too)
set -euo pipefail
cd "$(dirname "$0")/.."

status=0
while IFS= read -r file; do
  if ! perl -0777 -ne 's{/\*.*?\*/}{}gs; exit(/[^\x00-\x7F]/ ? 1 : 0)' "$file"; then
    echo "::error file=$file::raw non-ASCII character in CSS, use a CSS escape"
    status=1
  fi
done < <(git ls-files '*.css' ':!:**/dist/**')

for file in src/magento2-theme-storefront/web/dist/*.css; do
  [ -e "$file" ] || continue
  if ! perl -0777 -ne 'exit(/[^\x00-\x7F]/ ? 1 : 0)' "$file"; then
    echo "::error file=$file::built CSS is not ASCII"
    status=1
  fi
done

[ "$status" -eq 0 ] && echo "ok: shipped CSS is ASCII"
exit "$status"
