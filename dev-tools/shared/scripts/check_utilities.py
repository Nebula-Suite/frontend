#!/usr/bin/env python3
"""Assert that every CSS class an ADMIN template uses is actually emitted — free package included.

D37, mechanised. The free package's `app.css` scans a fixed list of Pro packages for Tailwind
classes. A package NOT on that list still renders correctly for as long as every utility it uses
happens to also be used by a package that IS scanned. The retrospective called that luck, and on
2026-08-05 the luck had already partly run out: nine classes in nebula-menu-manager's builder,
listing and setup wizard were emitted nowhere and had been silently doing nothing.

Nothing could have reported that. A missing utility is not a PHP error, not a console error, and
not visible to phpcs, phpstan, phpunit or nebula:lint. The page just renders slightly wrong. This
script is the detector, and it works whichever way a package chooses to solve D37: scanned by
app.css, or owning a stylesheet of its own like module-nebula-dashboard.

WHAT IT CHECKS

Every RAW TAILWIND UTILITY inside a `class="..."` attribute in a Pro package's adminhtml
templates and JS, against the class names actually present in:

  * the free theme's built `css/dist/app.css`, and
  * any stylesheet the Pro package ships itself.

Tokens are compared WHOLE. An earlier hand-rolled version of this matched prefixes and reported
`-left-1.5` as a missing `left-1`, which is the sort of false positive that gets a check switched
off.

WHAT IT DELIBERATELY IGNORES

  * `view/frontend/**` — storefront markup, scanned by the Hyva theme's own Tailwind build, and
    correctly absent from the ADMIN stylesheet. Flagging it would be noise about another build.
  * component classes. A package's own `.siteation-thing__part` is styled by that package's CSS,
    and D37 is about the utility layer, not about every class in the markup.
  * templates that render under Magento's admin theme rather than Nebula's, listed below with the
    reason. Nebula's stylesheet is simply the wrong oracle for those.
  * anything with a template placeholder in it, since the real class is decided at runtime.

WHY THE FREE PACKAGE IS NOW IN SCOPE

It was excluded by a single `d != root` in the package discovery, on the reasonable ground that
`app.css` is BUILT from the free package's own markup — Tailwind scans it, so by construction
every utility it uses is emitted. That is true today and stops being true the moment the
metapackage conversion lands.

`app.css` reaches the free package's templates through two globs that climb seven directory levels
to the package root's `code/`:

    @source "../../../../../../../code/Qoliber/**/*.{phtml,php,js,json}";
    @source "../../../../../../../code/Siteation/**/*.{phtml,php,js,json}";

After the conversion the theme is its own package and the modules are siblings in `vendor/`, so
both globs resolve to nothing and every utility used only in a module template silently stops
being emitted. Nothing else in the estate can see that: not phpcs, not phpstan, not phpunit, not
nebula:lint. The admin simply renders slightly wrong — which is the exact failure class this
script was written for, and the free package was the one place it did not look.

So this runs BEFORE the conversion to establish that the free package is clean, and after it to
prove the globs still reach. Renamed from `check_pro_utilities.py` for the same reason: the name
described a scope that was always an accident of where the risk had been noticed first.

Usage:  python3 scripts/check_utilities.py [package-root]
Exit:   0 every admin class is emitted, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_trees, sibling_note  # noqa: E402  (needs the scripts dir on the path first)

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

BUILT_CSS = 'design/adminhtml/Nebula/backend/web/css/dist/app.css'

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor'}

# Admin markup only. Storefront templates belong to the Hyva build.
MARKUP_SUFFIXES = {'.phtml', '.js', '.ts'}
ADMIN_MARKERS = ('/view/adminhtml/',)
SKIP_DIRS = frozenset({'.git', 'node_modules', 'vendor', 'Test', 'tests', 'view/frontend'})

# Templates that render under MAGENTO's admin theme rather than Nebula's, so Nebula's stylesheet
# is simply the wrong oracle for them. Each needs a reason, because a silent exclusion is how a
# check stops meaning anything.
#
# Emptied 2026-08-11 rather than left to rot. Its only entry was
# `templates/sidebar/theme-switcher-legacy.phtml`, exempted because it is drawn only when an
# administrator has switched AWAY from Nebula and is therefore styled by Magento's backend CSS.
# That reasoning is still correct, but the template moved into this package with the rest of
# `Siteation_AdminNebulaThemeSwitcher`, and this script scans SIBLING Pro packages only. The entry
# had stopped exempting anything — an exemption that covers no file reads, to the next person,
# as evidence that the case was considered and handled here. It is not.
NOT_RENDERED_BY_NEBULA: set[str] = set()

# Semantic hooks that are not utilities and are not meant to be emitted by the utility layer.
# Each needs a reason, because "used but not emitted" is the same signal for a dead class and for a
# deliberate JS anchor, and only one of those is a defect.
#
# All four came in with Magento's own invoice/creditmemo templates when Nebula rebuilt those pages,
# and they surfaced the day the free package entered this check's scope (2026-08-14).
NOT_A_UTILITY: dict[str, str] = {
    # Live. creditmemo/create/items.phtml:191 watches its inputs:
    #   jQuery('.qty-input, .order-subtotal-table input[type="text"]')
    # and totals.phtml carries a comment saying so. Removing it breaks the recalculation.
    'order-subtotal-table': 'JS selector — items.phtml watches its inputs',

    # Vestigial as far as this repository can tell: each appears only in its own class attribute,
    # with no selector, stylesheet or test referencing it. They are NOT removed here, deliberately.
    # These are core-derived pages that need a real invoice and a real credit memo to exercise, and
    # deleting a class that Magento's own admin JS might key on — on the page where money moves —
    # is not a change to make from a grep. Removal candidates for whoever next has those pages open
    # in a browser.
    'order-creditmemo-tables': 'vestigial from core; unreferenced, pending a browser check',
    'order-invoice-tables': 'vestigial from core; unreferenced, pending a browser check',
    'order-invoice-edit': 'vestigial from core; on the form whose id core JS uses, so left alone',
}

# Only RAW TAILWIND UTILITIES are in scope. D37 is about leaning on the free theme's utility layer,
# not about component classes: a package's own `.siteation-thing__part` is styled by that package's
# CSS wherever it keeps it, and flagging those made the first version of this script unreadable.
#
# Whole tokens only. An earlier version matched prefixes and reported `-left-1.5` as a missing
# `left-1`, which is exactly the kind of false positive that gets a check switched off.
UTILITY = re.compile(
    r'^-?(?:(?:sm|md|lg|xl|2xl|hover|focus|focus-within|focus-visible|active|disabled|'
    r'group-hover|group-open|peer-focus|dark|first|last|odd|even|open|print):)*'
    r'(?:'
    r'[pm][xytrbl]?-|gap(?:-[xy])?-|space-[xy]-|w-|h-|size-|min-[wh]-|max-[wh]-|'
    r'text-|bg-|border(?:-[trblxy])?(?:-|$)|rounded(?:-[a-z]+)?(?:-|$)|shadow(?:-|$)|'
    r'ring(?:-|$)|outline(?:-|$)|divide-[xy](?:-|$)|opacity-|z-|inset-|top-|right-|bottom-|left-|'
    r'grid-cols-|col-span-|row-span-|flex-|items-|justify-|self-|place-|order-|'
    r'font-|leading-|tracking-|line-clamp-|whitespace-|break-|truncate$|'
    r'cursor-|select-|pointer-events-|overflow-|object-|aspect-|'
    r'transition(?:-|$)|duration-|delay-|ease-|animate-|scale-|rotate-|translate-[xy]-|'
    r'flex$|grid$|block$|inline$|inline-block$|inline-flex$|hidden$|table$|table-cell$|contents$|'
    r'absolute$|relative$|fixed$|sticky$|static$|'
    r'uppercase$|lowercase$|capitalize$|italic$|underline$|antialiased$|sr-only$|'
    r'container$|mx-auto$|backdrop-blur(?:-|$)|blur(?:-|$)|filter$|isolate$'
    r')'
)


def classes_defined_in(css: str) -> set[str]:
    """Every class selector the stylesheet defines, unescaped back to markup spelling."""
    found = set()
    for raw in re.findall(r'\.((?:[\w-]|\\.)+)', css):
        found.add(re.sub(r'\\(.)', r'\1', raw))
    return found


def markup_files(package: Path):
    for path in package.rglob('*'):
        if not path.is_file() or path.suffix not in MARKUP_SUFFIXES:
            continue
        text = str(path)
        if is_inside(path, package, SKIP_DIRS):
            continue
        if any(text.endswith(excluded) for excluded in NOT_RENDERED_BY_NEBULA):
            continue
        if not any(marker in text for marker in ADMIN_MARKERS):
            continue
        yield path


def classes_used_in(package: Path) -> dict[str, set[str]]:
    """class token -> the files that use it."""
    used: dict[str, set[str]] = {}
    # Matches `class="..."` and, because the substring is the same, the inside of Alpine's
    # `:class="..."` bindings too. Those hold an EXPRESSION rather than a class list, so tokens
    # arrive wrapped in the expression's own quotes and punctuation and are trimmed below.
    attribute = re.compile(r'class="([^"]*)"|class=\'([^\']*)\'')

    for path in markup_files(package):
        try:
            text = path.read_text(errors='ignore')
        except OSError:
            continue
        for match in attribute.finditer(text):
            blob = match.group(1) or match.group(2) or ''
            # A class list built around a template placeholder is decided at runtime.
            if '<?' in blob or '${' in blob or '{{' in blob:
                continue
            for token in blob.split():
                # Strip the surrounding syntax of an Alpine expression: quotes, and the
                # punctuation of a ternary. A Tailwind variant colon is internal, never trailing,
                # so trimming only the ENDS cannot damage `hover:bg-gray-200`.
                token = token.strip('\'"(),:;?')
                if not token or token.startswith('$') or not UTILITY.match(token):
                    continue
                used.setdefault(token, set()).add(str(path.relative_to(package)))
    return used


def main(root: Path) -> int:
    built = root / BUILT_CSS
    if not built.is_file():
        # Two different situations, and they were one error message until 2026-08-17.
        #
        # In the free package, a missing app.css means it was not built, and that IS an error: the
        # oracle is meant to be committed.
        #
        # Anywhere else — a Pro package cloned on its own, which is the case this whole gate suite
        # was extracted to serve — there is no free package to have built anything. The oracle is
        # not late, it is elsewhere, and the answer is a skip. Reporting it as an error meant a
        # standalone Pro clone could not run the suite at all.
        if not (root / 'design/adminhtml/Nebula/backend').is_dir():
            print('skip: the free theme is not in this checkout, so there is no emitted-class '
                  'oracle to check against.')
            return 0

        print(f'error: {built} not found. Run `npm run build:css` first.', file=sys.stderr)
        return 1

    emitted = classes_defined_in(built.read_text())

    # `root` included, deliberately — see the header. It was excluded until 2026-08-14 because
    # app.css is built from its markup, which makes it clean by construction right up until the
    # metapackage conversion moves that markup out of the build's reach.
    packages, _ = estate_trees(root)

    problems: list[str] = []
    seen: set[str] = set()
    print(f'{"package":38} {"classes":>8} {"missing":>8}')

    for package in packages:
        # A package may ship its own stylesheet instead of leaning on the theme's utility layer.
        own = set()
        for sheet in package.rglob('view/adminhtml/web/**/*.css'):
            own |= classes_defined_in(sheet.read_text(errors='ignore'))

        used = classes_used_in(package)
        seen |= set(used)
        missing = {
            token: files for token, files in used.items()
            if token not in emitted and token not in own and token not in NOT_A_UTILITY
        }

        print(f'{package.name:38} {len(used):>8} {len(missing):>8}')
        for token, files in sorted(missing.items()):
            problems.append(f'  {package.name}  {token:26} {", ".join(sorted(files)[:2])}')

    stale = sorted(k for k in NOT_A_UTILITY if k not in seen)
    if stale:
        problems += [
            f'  NOT_A_UTILITY lists {token!r} and no admin markup uses it any more — remove it.'
            for token in stale
        ]

    if problems:
        print(
            '\nAdmin classes used but emitted nowhere. These render as nothing at all:\n',
            file=sys.stderr,
        )
        print('\n'.join(problems), file=sys.stderr)
        print(
            '\nEither the package needs the class in its own stylesheet, or it should use the free '
            'theme\'s component vocabulary (.nebula-btn, .nebula-alert) instead of a raw utility.',
            file=sys.stderr,
        )
        return 1

    # This said "Every admin class in every Pro package is emitted" unconditionally. On a bare
    # checkout no Pro package is on disk, so the gate asserted a result for trees it had not read.
    note = sibling_note(root, 'only this package\'s admin classes could be checked')
    print('\nEvery admin class in this checkout is emitted.' if note
          else '\nEvery admin class in every Pro package is emitted.')
    if note:
        print(note)
    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
