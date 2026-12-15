#!/usr/bin/env python3
"""Every admin route a Nebula definition points at resolves to a controller that exists.

WHAT THIS CATCHES

A grid's mass action, a row action and a form's toolbar button are all `"url": "route/controller/
action"` strings in JSON. Nothing reads them until a merchant clicks. When one is wrong, Magento
answers with its 404 page inside the admin shell — so the button is there, it looks right, it is
enabled, and pressing it takes the user to "page not found" with their selection lost.

`nebula:lint` validates a definition against its schema, which proves the string is a string.
`nebula:lint:options` proves an option source resolves. Neither has an opinion about whether the
route on the other end exists, and no PHP gate can have one: the URL is data.

It is the same shape as every other silent failure in this estate — correct-looking markup, no
error, no log line — and it is one grep away from being checkable, because Magento's own
`routes.xml` files say which module owns which front name.

HOW IT RESOLVES

`<frontName>/<controller>/<action>` becomes `<Module>/Controller/Adminhtml/<Controller>/<Action>.php`,
with the front name looked up in every adminhtml `routes.xml` in the estate AND in the host Magento
install. A front name can be claimed by several modules (that is how `<route id="adminhtml">` is
extended), so ANY module providing the file is a pass.

Controller path segments are underscore-separated and become directories:
`sales/order_create/start` -> `Sales/Controller/Adminhtml/Order/Create/Start.php`. Magento matches
these case-insensitively on the filesystem, so the comparison here is case-insensitive too.

WHAT IT SKIPS, AND WHY THAT IS NOT A GAP

Routes owned by modules that are not installed. This estate's definitions restyle core admin pages,
so they legitimately point at `catalog`, `sales`, `customer` and friends; on an install without one
of those the definition is inert rather than broken. A route whose FRONT NAME is unknown is skipped
with a note rather than failed, and the note is printed, because "skipped 40 of 62" is a result the
reader needs to see.

Usage:  python3 scripts/check_definition_routes.py [package-root]
Exit:   0 every resolvable route resolves, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_trees, sibling_note  # noqa: E402  (needs the scripts dir on the path first)

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor'}

# "route/controller/action" — three lowercase-ish segments. Deliberately not matching a bare
# "route/controller": Magento defaults the action to `index`, and a definition that relies on that
# is legitimate.
URL = re.compile(r'"url"\s*:\s*"([a-z0-9_]+)/([a-z0-9_]+)/([a-zA-Z0-9_]+)"')


def front_names(roots: list[Path]) -> dict[str, list[Path]]:
    """front name -> the module directories that claim it, across every adminhtml routes.xml."""
    claims: dict[str, list[Path]] = {}

    for root in roots:
        for routes in root.glob('**/etc/adminhtml/routes.xml'):
            # RELATIVE to the search root, not absolute. The exclusion exists to skip a vendor/
            # directory nested inside a package; when the host Magento's own vendor/ IS a search
            # root, an absolute check matches every path under it and silently skips all of core.
            # Measured when it did: 10 URLs checked and 52 reported as "modules not installed",
            # naming catalog, sales and cms — which are installed. A skip that reads like a pass.
            if NOT_A_PACKAGE & set(routes.relative_to(root).parts):
                continue
            try:
                tree = ET.parse(routes)
            except ET.ParseError:
                continue

            # <router id="admin"><route id="x" frontName="y"><module name="Vendor_Module"/>
            for route in tree.getroot().iter('route'):
                # BOTH the id and the frontName. `<route id="adminhtml" frontName="admin">` is the
                # core admin router, and admin URLs are written with the ID — `adminhtml/cache/
                # massRefresh` — while the frontName is what appears in the browser. Keying on the
                # frontName alone lost every `adminhtml/*` definition in the estate and reported
                # Magento's own cache controllers as missing.
                names = {n for n in (route.get('id'), route.get('frontName')) if n}
                if not names:
                    continue
                # The module that OWNS the route is the one whose etc/ this is; <module> children
                # are additional claimants, and both can provide the controller.
                owner = routes.parent.parent.parent
                extra = [owner]

                for module in route.iter('module'):
                    declared = (module.get('name') or '').replace('_', '/')
                    if declared:
                        extra += [
                            c for c in root.glob(f'**/{declared}')
                            if not (NOT_A_PACKAGE & set(c.relative_to(root).parts))
                        ]

                for name in names:
                    claims.setdefault(name, []).extend(extra)

    return claims


# PHP reserved words cannot be class names, so Magento appends "Action" — `new` becomes
# `NewAction.php`. Taken verbatim from \Magento\Framework\App\Router\ActionList rather than
# guessed at: the first version of this check hardcoded nothing and reported five false positives,
# every one of them a perfectly ordinary `new` action with a `NewAction.php` beside it. A resolver
# that does not know the framework's own rule is a resolver that reports correct code as broken.
RESERVED = {
    'abstract', 'and', 'array', 'as', 'break', 'callable', 'case', 'catch', 'class', 'clone', 'const',
    'continue', 'declare', 'default', 'die', 'do', 'echo', 'else', 'elseif', 'empty', 'enddeclare',
    'endfor', 'endforeach', 'endif', 'endswitch', 'endwhile', 'eval', 'exit', 'extends', 'final',
    'finally', 'fn', 'for', 'foreach', 'function', 'global', 'goto', 'if', 'implements', 'include',
    'instanceof', 'insteadof', 'interface', 'isset', 'list', 'match', 'namespace', 'new', 'or',
    'print', 'private', 'protected', 'public', 'require', 'return', 'static', 'switch', 'throw',
    'trait', 'try', 'unset', 'use', 'var', 'void', 'while', 'xor', 'yield',
}


def controller_exists(module: Path, controller: str, action: str) -> bool:
    """`order_create` + `start` -> Controller/Adminhtml/Order/Create/Start.php, case-insensitively."""
    parts = [segment.capitalize() for segment in controller.split('_')]
    if action.lower() in RESERVED:
        action += 'Action'
    wanted = ('Controller/Adminhtml/' + '/'.join(parts) + '/' + action[:1].upper() + action[1:] + '.php')

    direct = module / wanted
    if direct.is_file():
        return True

    # Magento resolves these case-insensitively; macOS usually is too, but Linux CI is not, and a
    # definition written as `massDelete` against a file named `MassDelete.php` must pass on both.
    base = module / 'Controller' / 'Adminhtml'
    if not base.is_dir():
        return False

    target = wanted.lower()

    return any(str(p.relative_to(module)).lower() == target for p in base.rglob('*.php'))


def main(root: Path) -> int:
    packages, _ = estate_trees(root)

    # The host Magento, when there is one: most of these routes are core's.
    search = list(packages)
    host = root
    while host != host.parent:
        host = host.parent
        if (host / 'app/etc/env.php').is_file() and (host / 'vendor').is_dir():
            search.append(host / 'vendor')
            break

    claims = front_names(search)

    checked = 0
    skipped: dict[str, int] = {}
    problems: list[str] = []

    for package in packages:
        for definition in sorted(package.glob('code/*/*/view/adminhtml/**/*.json')):
            try:
                text = definition.read_text()
            except OSError:
                continue

            for front, controller, action in set(URL.findall(text)):
                owners = claims.get(front)
                if not owners:
                    skipped[front] = skipped.get(front, 0) + 1
                    continue

                checked += 1
                if any(controller_exists(o, controller, action) for o in owners):
                    continue

                problems.append(
                    f'  {definition.relative_to(package.parent)}\n'
                    f'      "{front}/{controller}/{action}" resolves to no controller.\n'
                    f'      Looked in: {", ".join(sorted({o.name for o in owners}))}\n'
                    f'      A button pointing here renders, enables, and lands on 404.'
                )

    if problems:
        print('definition route check FAILED:\n', file=sys.stderr)
        print('\n'.join(sorted(set(problems))), file=sys.stderr)
        return 1

    note = ''
    if skipped:
        total = sum(skipped.values())
        note = (f'; {total} skipped on {len(skipped)} unknown front name(s) '
                f'({", ".join(sorted(skipped))}) — those modules are not installed here')

    print(f'definition routes: {checked} action URL(s) resolve to a controller{note}.')

    absent = sibling_note(root, 'only this repository\'s definitions were resolved')
    if absent:
        print(absent)

    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
