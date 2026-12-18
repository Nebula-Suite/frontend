#!/usr/bin/env python3
"""No registered module ships with zero unit tests.

THE FLOOR, AND WHY IT IS THIS ONE

The obvious target is a coverage percentage, and it is the wrong one. No line-coverage report
exists anywhere in this stack, so adopting a percentage would mean inventing the instrument and the
goal in the same change — and the goal would then be met by tests written to a number. "No module
at zero" needs no new instrument, is impossible to satisfy dishonestly in a way that helps, and
draws the line where the real risk is: a module nothing has ever executed.

WHY REGISTERED

`registration.php` is already the estate's answer to "is this a module that ships", enforced by
check_registration.py, which also holds the list of modules deliberately left out and why. Reusing
it means this check inherits that reasoning instead of keeping a second list that can disagree with
the first. `Qoliber_NebulaCrudFixture` is the case in point: it is a fixture the CRUD generator
tests generate against, it is deliberately unregistered, and holding it to a test floor would be
holding a test to a test floor.

WHAT COUNTS

A file matching `Test/Unit/**/*Test.php` inside the module. Not a count, not a ratio — presence.
A module with one meaningful test passes; the point of the floor is that SOMETHING executes the
code, so the next change to it fails visibly rather than silently.

That deliberately admits a module with one thin test. The alternative — a minimum count — is a
number to satisfy, and this estate has already spent two days emptying a baseline that worked
exactly that way.

Sibling Pro packages are checked too, on the same rule and the same discovery every other check
here uses.

Usage:  python3 scripts/check_module_tests.py [package-root]
Exit:   0 every registered module has at least one unit test, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_trees, is_read_only_mirror, mirror_skip_note, packages_in, sibling_note  # noqa: E402  (needs the scripts dir on the path first)

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor'}


# A loader registration.php names the modules it pulls in by path, relative to itself.
LOADED = re.compile(r'code/(\w+)/(\w+)/registration\.php')

# A self-registering registration.php names itself, and its directory IS the module.
# `\Magento\Framework\Component\ComponentRegistrar::…` is shipped by the estate today
# (Nebula-Admin's Nebula_Theme writes both halves fully qualified), so the leading namespace is
# optional on each. Requiring the bare spelling made one of 73 registration files unreadable — a
# false red for a spelling we ship, hidden only because that file is reached through the root
# loader rather than scanned at a package root.
QUALIFIER = r'(?:\\?[\w\\]*\\)?'
SELF_REGISTERED = re.compile(
    QUALIFIER + r'ComponentRegistrar::register\s*\(\s*' + QUALIFIER
    + r'ComponentRegistrar::MODULE\s*,\s*[\'"](\w+)_(\w+)[\'"]',
    re.S,
)

# A theme is a registration this check deliberately reads and discards, which is different from
# one it cannot read at all. Keeping them apart is what stops a themes-only repository — a split
# mirror of `magento2-theme-storefront`, say — being reported as an unreadable layout.
REGISTERS_A_THEME = re.compile(QUALIFIER + r'ComponentRegistrar::THEME')


def registered_modules(package: Path) -> set[tuple[str, str, Path]]:
    """(vendor, module, module directory) for every module a repository registers.

    Three layouts, and reading only the first is how this check came to pass over nothing:

    * `Nebula-Admin` is one package whose root registration.php is a LOADER listing
      `code/<Vendor>/<Module>/registration.php`.
    * `nebula-pro` is a monorepo whose packages each carry their own loader, listing the same
      shape relative to the package.
    * `nebula-storefront` is a monorepo whose packages ARE modules: each registration.php calls
      `ComponentRegistrar::register(ComponentRegistrar::MODULE, 'Vendor_Module', __DIR__)`, and
      the module directory is the package root itself.

    The first version knew only the loader shape and regexed the repository's root file. In both
    monorepos that matched nothing, so the floor reported "0 registered module(s), every one has a
    unit test" — true, green, and about no modules at all (#45).

    THEME registrations are deliberately not modules. A theme ships templates and layout, has no
    unit under Test/Unit, and holding it to a module test floor would demand a test of nothing.

    A tree with no registration.php registers nothing — a metapackage or a docs repo, not a
    failure.
    """
    found: set[tuple[str, str, Path]] = set()

    for tree in packages_in(package):
        registration = tree / 'registration.php'
        if not registration.is_file():
            continue

        text = registration.read_text()

        loaded = set(LOADED.findall(text))
        if loaded:
            found |= {(vendor, module, tree / 'code' / vendor / module)
                      for vendor, module in loaded}
            continue

        found |= {(vendor, module, tree) for vendor, module in SELF_REGISTERED.findall(text)}

    return found


def shipped_php(module_dir: Path) -> list[Path]:
    """The module's own PHP, excluding its tests.

    Extracted on 2026-09-19 so the exclusion is reachable by a test. `Test` is matched as a
    directory name beneath `module_dir` rather than as text in the absolute path, which is what
    made a checkout under any directory called `Test` count zero PHP files and report every module
    as untested-with-nothing-in-it.
    """
    return [p for p in module_dir.rglob('*.php')
            if not is_inside(p, module_dir, {'Test'} | NOT_A_PACKAGE)]


def has_unit_test(module_dir: Path) -> bool:
    """A unit test belonging to THIS module, not one vendored beneath it.

    In the self-registering layout the module directory is the package root, so an unfiltered
    rglob reaches `vendor/` and `node_modules/` and hands back a pass for a module with no test of
    its own — this check's own defect one level down. `NOT_A_PACKAGE` already names the three
    directories that are never ours.
    """
    return any(p for p in module_dir.rglob('Test/Unit/**/*Test.php')
               if not is_inside(p, module_dir, NOT_A_PACKAGE))


def main(root: Path) -> int:
    if is_read_only_mirror(root):
        print(mirror_skip_note(root))
        return 0

    packages, _ = estate_trees(root)

    untested: list[str] = []
    checked = 0

    unreadable: list[str] = []

    for package in packages:
        for tree in packages_in(package):
            registration = tree / 'registration.php'
            if not registration.is_file():
                continue
            text = registration.read_text()
            if not (LOADED.search(text) or SELF_REGISTERED.search(text)
                    or REGISTERS_A_THEME.search(text)):
                unreadable.append(str(registration.relative_to(package.parent)))

        for vendor, module, module_dir in sorted(registered_modules(package)):
            checked += 1
            if has_unit_test(module_dir):
                continue

            php = shipped_php(module_dir)
            untested.append(
                f'  {vendor}_{module} ({package.name}): {len(php)} PHP file(s), no unit test.'
            )

    # A registration.php this check cannot read at all means discovery may have passed over
    # modules without saying so, and that silence is the defect the gate exists to prevent: it
    # reported "0 registered module(s), every one has a unit test" in both monorepos for as long
    # as it has existed (#45). A shape this check does not know fails loudly here rather than
    # passing quietly. A file that registers only a theme is READ and discarded, not unreadable —
    # a themes-only repository legitimately has no modules and is not a failure.
    if unreadable:
        print(
            'module test floor FAILED — these registration.php files match no shape this check '
            'knows, so it cannot say whether they register modules:\n',
            file=sys.stderr,
        )
        print('\n'.join(f'  {path}' for path in sorted(unreadable)), file=sys.stderr)
        print(
            '\nIt reads three: a loader naming code/<Vendor>/<Module>/registration.php, a\n'
            "self-registering ComponentRegistrar::register(ComponentRegistrar::MODULE,\n"
            "'Vendor_Module', __DIR__), and a THEME registration, which is not a module.\n"
            'Teach this check the fourth shape rather than leaving the floor silent about it.',
            file=sys.stderr,
        )
        return 1

    if untested:
        print('module test floor FAILED — these ship and nothing executes them:\n', file=sys.stderr)
        print('\n'.join(untested), file=sys.stderr)
        print(
            '\nAdd at least one test under code/<Vendor>/<Module>/Test/Unit/. The floor is presence, '
            'not a count: something has to run the code so the next change to it fails visibly.\n'
            'A module that genuinely ships no logic should not be registered — say so in '
            'check_registration.py\'s DELIBERATELY_UNREGISTERED instead of testing nothing.',
            file=sys.stderr,
        )

        return 1

    print(f'module test floor: {checked} registered module(s), every one has a unit test.')

    note = sibling_note(root, 'only this repository\'s modules were counted')
    if note:
        print(note)

    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
