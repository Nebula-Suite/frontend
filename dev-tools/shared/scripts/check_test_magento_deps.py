#!/usr/bin/env python3
"""Every Magento namespace the unit suites reference is declared in magento-test-deps.json.

WHY THIS EXISTS

The unit tests type-hint against real Magento classes — not only `magento/framework`, but module
classes like `Magento\\Store\\Model\\System\\Store`. On a developer machine that is invisible,
because `dev-tools/bootstrap.php` walks up and borrows the surrounding install's autoloader, and
every Magento class in the estate is already there. In CI there is no Magento, which is the one
reason the phpunit step in ci.yml still carries `continue-on-error`.

Fixing that means installing *some* Magento in CI, and the choice was between the full
`product-community-edition` and a narrow list of the modules the tests actually reference. The
plan's objection to the narrow list was the right one: it is discovered empirically, so it drifts,
and the drift is silent — a test that references a module nobody installed simply errors in CI, in
a job that is already advisory, next to the errors caused by there being no Magento at all.

So the list is declared in `dev-tools/magento-test-deps.json` and this script holds it to the code.
It is the same shape as the composer constraint contract: the fact lives in one file, and a gate
fails when the file and the code disagree.

WHAT IT CHECKS

  * every `Magento\\<Something>` namespace referenced from a `Test/Unit` file maps to a declared
    package, or to an explicitly reasoned entry in `not_packages`.
  * nothing is declared that no test references. A dependency list that only grows is a list that
    eventually installs the whole platform again, one forgotten entry at a time.

WHAT IT DOES NOT CHECK

Whether the packages resolve, or whether the suite passes against them. That needs a Magento in CI,
which is the thing this is groundwork for. This is the cheap half, and it is the half that rots.

A repository whose packages are the modules (nebula-storefront: `packages/*/Test/Unit`, no `code/`)
is read on its own, with its own `dev-tools/magento-test-deps.json`.

Sibling discovery mirrors `check_composer_manifests.py` and the `pro` phpunit suite: Pro packages
sit beside this repo, and a bare CI checkout simply has none, so only this repo's tests are read.

Usage:  python3 scripts/check_test_magento_deps.py [package-root]
Exit:   0 declaration and code agree, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_packages, is_module_monorepo, own_files  # noqa: E402

# `use Magento\Foo\Bar;` and inline `\Magento\Foo\Bar::class`. Both forms appear, and a test that
# only ever writes the fully-qualified form still needs the class on the autoloader.
IMPORT = re.compile(r"^use\s+(Magento\\[A-Za-z0-9_\\]+)", re.M)
INLINE = re.compile(r"\\(Magento\\[A-Za-z0-9_\\]+)")


def namespaces_referenced(root: Path) -> dict[str, set[str]]:
    """Second-level Magento namespace -> the test files that reference it."""
    found: dict[str, set[str]] = {}
    # A repository whose packages ARE the modules keeps its tests at `packages/*/Test/Unit`.
    tests = (
        [p for p in own_files(root, "*.php") if "Test/Unit" in p.as_posix()]
        if is_module_monorepo(root)
        else sorted(root.glob("code/*/*/Test/Unit/**/*.php"))
    )
    for path in tests:
        source = path.read_text()
        for match in set(IMPORT.findall(source)) | set(INLINE.findall(source)):
            parts = match.split("\\")
            # `Magento\` on its own turns up in prose inside docblocks. It names no class.
            if len(parts) < 2 or not parts[1]:
                continue
            found.setdefault(f"Magento\\{parts[1]}", set()).add(str(path))
    return found


def main(root: Path) -> int:
    declaration = json.loads((root / "dev-tools" / "magento-test-deps.json").read_text())
    declared = set(declaration["modules"])
    excused = {k for k in declaration["not_packages"] if not k.startswith("_")}

    # Such a repository answers about its own tests only: its manifest is its own, and a sibling's
    # namespaces would be reported undeclared here and its entries kept alive from there.
    roots = [root] if is_module_monorepo(root) else [root] + sorted(
        d for d in estate_packages(root)
        if d.is_dir() and d != root and (d / "composer.json").is_file()
    )

    referenced: dict[str, set[str]] = {}
    for candidate in roots:
        for namespace, files in namespaces_referenced(candidate).items():
            referenced.setdefault(namespace, set()).update(files)

    problems: list[str] = []

    for namespace in sorted(referenced):
        if namespace == "Magento\\Framework" or namespace in declared or namespace in excused:
            continue
        example = sorted(referenced[namespace])[0]
        problems.append(
            f"  {namespace} is referenced by {len(referenced[namespace])} test file(s) but is not "
            f"declared.\n      first: {example}\n      Add it to dev-tools/magento-test-deps.json "
            f"`modules`, or to `not_packages` with the reason it is not one."
        )

    for namespace in sorted(declared - set(referenced)):
        problems.append(
            f"  {namespace} is declared but no test references it. Remove it — a dependency list "
            f"that only grows installs the whole platform again, one forgotten entry at a time."
        )

    if problems:
        print("magento test dependency check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        return 1

    modules = len(declared)
    files = len({f for files in referenced.values() for f in files})
    print(
        f"magento test deps: {files} test file(s) reference {len(referenced)} Magento namespace(s); "
        f"all covered by magento/framework + {modules} declared module(s)."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
