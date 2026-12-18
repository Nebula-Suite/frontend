#!/usr/bin/env python3
"""The built `app.css` still emits everything the recorded baseline says it does.

WHY THIS EXISTS, AND WHY IT IS TEMPORARY BY DESIGN

The metapackage conversion (P1-G3) moves the theme into its own package and the modules into
`vendor/` siblings. `css/source/app.css` reaches the module templates through two globs that climb
seven directory levels to the package root:

    @source "../../../../../../../code/Qoliber/**/*.{phtml,php,js,json}";
    @source "../../../../../../../code/Siteation/**/*.{phtml,php,js,json}";

After the move both resolve to nothing. Tailwind does not warn about a `@source` that matches no
files — it simply has less to scan — so every utility used ONLY in a module template stops being
emitted, and the admin renders slightly wrong. No error, nothing logged, invisible to phpcs,
phpstan, phpunit and `nebula:lint`. It is the worst failure shape in this estate and the conversion
walks straight into it.

`dev-tools/app-css-baseline.json` is the state before the move. This asserts the state after it.

WHAT IT COMPARES

Both, in this order:

  * the CLASS SET — the meaningful assertion. A class in the baseline and not in the build is a
    utility that stopped being emitted, which is exactly the defect.
  * the BYTE COUNT — the strictest convenient proxy, usable because the build is deterministic
    (verified 2026-08-14: two consecutive builds, identical bytes). Reported as a warning rather
    than a failure when the class set matches, because a Tailwind upgrade can change formatting
    without changing meaning, and failing on that would train people to regenerate the baseline —
    which is how a baseline stops being evidence.

A class in the build and NOT in the baseline is fine and is reported as a count only: the
conversion is allowed to emit more, and normal development adds classes.

AFTER THE CONVERSION IS PROVEN, DELETE BOTH THIS AND THE BASELINE. A frozen snapshot of a build
output is a maintenance cost that earns its keep for exactly one change. Leaving it behind would
mean every future utility addition has to update a file whose only purpose has already been served.

Usage:  python3 scripts/check_app_css_baseline.py [package-root]
Exit:   0 nothing the baseline recorded has gone missing, 1 otherwise.
"""

from __future__ import annotations

import hashlib
import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import theme_dir  # noqa: E402  (needs the scripts dir on the path first)

BUILT_TAIL = 'web/css/dist/app.css'
BASELINE = 'dev-tools/app-css-baseline.json'

# A class token inside a SELECTOR: an escaped character (`\.` for a literal dot, `\32 ` for a
# leading digit) or an ident character. Applied only to selector positions, never to the whole
# file — a dot-token regex over the full text also matches decimal fractions inside declaration
# VALUES (`padding:.018rem` reads as class `018`), and those phantoms then sit in a baseline the
# gate fires on. Measured on Nebula-Admin's baseline before the fix: 133 of 1,819 recorded
# entries were value fragments, and a PR that legitimately removed a declaration paid the tax of
# diagnosing its own decimals (#23, found on Nebula-Admin#217).
CLASS = re.compile(r'\.((?:\\[0-9a-fA-F]{1,6} ?|\\.|[A-Za-z0-9_-])+)')

# The prelude before every `{`: a selector list, or an at-rule head (`@media …`, `@keyframes x`),
# which is skipped. Comments are stripped first so a class name in a comment is not recorded —
# the build already guards against comment-harvested utilities, and the extractor must not
# reintroduce them from its own side.
COMMENT = re.compile(r'/\*.*?\*/', re.S)
PRELUDE = re.compile(r'(?:(?<=[{};])|^)([^{};]+)\{')

ESCAPE = re.compile(r'\\([0-9a-fA-F]{1,6}) ?|\\(.)')


def _unescape(token: str) -> str:
    return ESCAPE.sub(
        lambda m: chr(int(m.group(1), 16)) if m.group(1) is not None else m.group(2),
        token,
    )


def classes_in(css: str) -> set[str]:
    found: set[str] = set()
    for prelude in PRELUDE.findall(COMMENT.sub('', css)):
        if prelude.lstrip().startswith('@'):
            continue
        for token in CLASS.findall(prelude):
            found.add(_unescape(token))
    return found


def main(root: Path) -> int:
    baseline_path = root / BASELINE
    built = f'{theme_dir(root)}/{BUILT_TAIL}'
    built_path = root / built

    if not baseline_path.is_file():
        print(f'{BASELINE} is absent — the conversion is proven and it was removed, or it was '
              f'never recorded. Nothing to check.')
        return 0

    if not built_path.is_file():
        print(f'error: {built} not found. Run `npm run build:css` in the web directory first.',
              file=sys.stderr)
        return 1

    baseline = json.loads(baseline_path.read_text())
    raw = built_path.read_bytes()
    built = classes_in(raw.decode(errors='replace'))
    recorded = set(baseline['classes'])

    lost = sorted(recorded - built)
    gained = len(built - recorded)

    if lost:
        print(
            f'app.css lost {len(lost)} class(es) that the baseline recorded.\n\n'
            f'If this follows the metapackage conversion, the `@source` globs in\n'
            f'css/source/app.css no longer reach the module templates. Tailwind does not warn\n'
            f'about a glob that matches nothing — it just emits less.\n',
            file=sys.stderr,
        )
        for name in lost[:40]:
            print(f'  .{name}', file=sys.stderr)
        if len(lost) > 40:
            print(f'  … and {len(lost) - 40} more', file=sys.stderr)

        return 1

    digest = hashlib.sha256(raw).hexdigest()
    note = ''
    if len(raw) != baseline['bytes'] or digest != baseline['sha256']:
        note = (f'\n  note: {len(raw)} bytes against a recorded {baseline["bytes"]}. Every recorded '
                f'class is still emitted, so this is formatting or additions rather than loss.')

    print(
        f'app.css baseline: all {len(recorded)} recorded class(es) still emitted'
        + (f', {gained} added' if gained else '')
        + '.' + note
    )

    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
