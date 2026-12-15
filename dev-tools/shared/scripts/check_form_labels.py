#!/usr/bin/env python3
"""Assert that every form control in a cleaned package has an accessible name.

Chrome DevTools reports two issues on the Nebula CMS inspector, and neither is specific to it:

    No label associated with a form field
    A form field element should have an id or name attribute

Both come out of Alpine-rendered field loops, which is the same pattern in the inspector, the
settings drawer, the translate panel, the rule editor, the menu-manager wizard and the image
editor. The whole estate had 204 unnamed controls and 100 labels pointing at nothing when this was
first measured on 2026-08-07.

WHY A SCRIPT AND NOT A ONE-OFF SWEEP

Nothing else can report it. An unnamed control is not a PHP error, not a console error, and
invisible to phpcs, phpstan, phpunit, nebula:lint and every render test: the page looks right, the
label just does not focus the field and a screen reader reads the two as unrelated. The next Alpine
field loop reintroduces it and only a DevTools panel nobody has open would say so.

WHAT COUNTS AS NAMED

  * wrapped in its own `<label>…</label>` — the implicit association, no id needed
  * `aria-label` / `aria-labelledby`
  * an `id`, including Alpine's `:id`

A `placeholder` is deliberately NOT enough. It disappears the moment the field has focus, which is
when the author most needs to know what they are typing into.

WHAT IT DELIBERATELY DOES NOT CHECK

That a `for` actually RESOLVES to the control it names. In an Alpine field loop both sides are
expressions (`:for="fieldId"` against `:id="fieldId"`), one id serves a row that does not exist
until render, and no amount of reading the template proves the two meet. That is the runtime
oracle's job: `tests/playwright/specs/pro-admin-routes.spec.ts` walks the rendered controls and
asserts each has a name the accessibility tree agrees with.

So this script and that test are halves of one check. This half catches the structural gap the
DevTools messages name (no id at all, a label pointing at nothing); the other half catches an id
that exists but points somewhere wrong.

WHAT NEEDS NO NAME

`hidden`, `submit`, `button`, `reset` and `image` inputs. A hidden field has nothing to label and
the other four carry their own text.

HOW IT RATCHETS

`CLEAN` lists the packages that have been swept, and only those are held to zero. **As of
2026-08-11 that is every package**, so any finding at all is now a hard failure and the list only
exists so a new package starts as a work list rather than as an immediate red gate.

Deliberately NOT a per-package error budget. A number to stay under is a baseline, and two days
were spent emptying one of those.

Usage:  python3 scripts/check_form_labels.py [package-root]
Exit:   0 every CLEAN package is at zero, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_packages, sibling_note  # noqa: E402

# Shared with check_a11y.py since 2026-08-13. Both need the same three things, and both need them
# for the same non-obvious reasons — see nebula_templates.py, where each one carries the bug that
# put it there.
from nebula_templates import TAG_BODY, has_attribute, line_of, summarise, without_php  # noqa: E402

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor'}
SKIP_DIRS = frozenset({'.git', 'node_modules', 'vendor', 'Test', 'tests'})

# Packages swept and held to zero. Add a package here in the commit that cleans it, never before.
#
# A name here that matches no directory is a FAILURE, not a no-op — see `main`. On 2026-08-11
# `m2-nebula` was renamed to `Nebula-Admin` and `module-nebula-passkey` was absorbed into it, and
# this set still named both. Neither directory existed, so both dropped out of the sweep in
# silence: the run printed three packages instead of six and said "every swept package is at
# zero", which was true and useless. The largest package in the estate had stopped being gated.
CLEAN: set[str] = {
    'Nebula-Admin',
    # Added 2026-08-17 with its CI: one adminhtml template, measured at zero unnamed controls and
    # zero orphan labels. Without an entry here the gate skips in that package's own bare clone,
    # which is the checkout the entry exists to make meaningful — it is already in check_a11y's
    # CLEAN for all four of its dimensions.
    'module-nebula-category-hero',
    'module-nebula-cms',
    'module-nebula-image',
    'module-nebula-translate',
    'nebula-menu-manager',
}

CONTROL = re.compile(r'<(input|select|textarea)\b' + TAG_BODY + '>', re.IGNORECASE)
LABEL_BLOCK = re.compile(r'<label\b' + TAG_BODY + r'>.*?</label>', re.IGNORECASE | re.DOTALL)
LABEL_OPEN = re.compile(r'<label\b' + TAG_BODY + '>', re.IGNORECASE)
TYPE = re.compile(r'\btype\s*=\s*["\']?([\w-]+)', re.IGNORECASE)

NEEDS_NO_NAME = {'hidden', 'submit', 'button', 'reset', 'image'}

def control_kind(tag: str) -> str:
    if tag[:7].lower() == '<select':
        return 'select'
    if tag[:9].lower() == '<textarea':
        return 'textarea'
    found = TYPE.search(tag)

    return found.group(1).lower() if found else 'text'


def scan(path: Path) -> tuple[list[str], list[str]]:
    """(controls with no accessible name, labels associated with nothing) as reportable lines."""
    text = without_php(path.read_text(errors='replace'))
    label_spans = [(m.start(), m.end()) for m in LABEL_BLOCK.finditer(text)]

    unnamed = []
    for m in CONTROL.finditer(text):
        tag = m.group(0)
        if control_kind(tag) in NEEDS_NO_NAME:
            continue
        if any(start <= m.start() < end for start, end in label_spans):
            continue
        if has_attribute('aria-label', tag) or has_attribute('aria-labelledby', tag):
            continue
        if has_attribute('id', tag):
            continue

        unnamed.append(f'{path}:{line_of(text, m.start())}: {summarise(tag)}')

    orphans = []
    for m in LABEL_BLOCK.finditer(text):
        block = m.group(0)
        head = LABEL_OPEN.match(block).group(0)
        if has_attribute('for', head) or CONTROL.search(block):
            continue

        orphans.append(f'{path}:{line_of(text, m.start())}: {summarise(head)}')

    return unnamed, orphans


def main(package_root: str) -> int:
    root = Path(package_root).resolve()
    siblings = estate_packages(root)

    failed = False

    # THE ESTATE SWEEP AND THE STANDALONE CLONE ARE TWO DIFFERENT RUNS.
    #
    # This check discovers packages by looking beside itself, so in a developer checkout it sweeps
    # the whole estate and the CLEAN list is a statement about that estate. A repository cloned on
    # its own has no siblings at all, and there the same list describes packages that were never
    # expected to be present. Asserting over it there reported every other Nebula package as
    # missing — which is how a bare Pro clone, the case the shared gate package exists for, could
    # not run this gate at all.
    names = {p.name for p in siblings}
    standalone = names <= {root.name}

    # ARE WE SWEEPING THE ESTATE, OR ONE MONOREPO'S PACKAGES?
    #
    # The sweep discovers packages beside itself, so what "beside" means depends on where it runs.
    # In the developer checkout the neighbours are repositories and CLEAN is a statement about all
    # of them. Inside a monorepo — `nebula-pro/packages/`, since 2026-08-18 — the neighbours are
    # that repository's own packages, and the CLEAN entries naming OTHER repositories are not
    # missing, they are simply somewhere else. Asserting over them there reported the admin and the
    # storefront as having stopped being swept, from a run that was never looking at them.
    #
    # The tell is two directories up: `nebula-pro/packages/module-nebula-cms` sits inside a
    # repository that carries a composer.json, while `package-source/siteation/Nebula-Admin` sits
    # in a plain directory of checkouts that does not.
    in_monorepo = (root.parent.parent / 'composer.json').is_file()

    if standalone and root.name not in CLEAN:
        print(f'skip: {root.name} has not been swept for form labels, so nothing here is held '
              f'to zero. Sweep it, then add it to CLEAN in the same commit.')

        return 0

    # A held package that is not beside this one is a package this run could not read, which is the
    # same state as a bare checkout: report what was swept and say the rest was not, as a partial.
    # Failing here made a missing sibling look like a regression in the code under test.
    missing = [] if standalone or in_monorepo else sorted(CLEAN - names)
    if missing:
        print('Held to zero but not checked out beside this one, so not swept in this run:\n  '
              + '\n  '.join(missing)
              + '\nIf a package was renamed or absorbed, rename or remove its entry in CLEAN.')

    print(f'{"package":34}{"unnamed":>9}{"orphan labels":>15}   status')

    for package in siblings:
        unnamed: list[str] = []
        orphans: list[str] = []
        for template in sorted(package.rglob('*.phtml')):
            if is_inside(template, package, SKIP_DIRS):
                continue
            found, orphaned = scan(template)
            unnamed += found
            orphans += orphaned

        if not unnamed and not orphans and package.name not in CLEAN:
            continue

        clean = package.name in CLEAN
        total = len(unnamed) + len(orphans)
        status = 'ok' if total == 0 else ('FAILED' if clean else 'not swept yet')
        print(f'{package.name:34}{len(unnamed):>9}{len(orphans):>15}   {status}')

        if clean and total:
            failed = True
            for line in unnamed + orphans:
                print(f'    {line}')

    if failed:
        print('\nA swept package regressed. Give the control an id a label points at, wrap it in '
              'its own label, or say why it needs neither with aria-label.')

        return 1

    print('\nEvery swept package is at zero.')

    note = sibling_note(root, 'only this package could be swept for form labels')
    if note is None and missing:
        note = (f'could not check the siblings: {len(missing)} held package(s) are not checked out '
                f'beside {root.name}, so they were not swept for form labels')
    if note:
        print(note)

    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1] if len(sys.argv) > 1 else '.'))
