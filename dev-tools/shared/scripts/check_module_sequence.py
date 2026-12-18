#!/usr/bin/env python3
"""Every Magento module a package's PHP actually uses is declared in its composer require.

WHY THIS EXISTS

`module-nebula-category-hero` has sequenced `Magento_PageCache` in `etc/module.xml` since the day
its cache plugin was written, and its `composer.json` has never required
`magento/module-page-cache`. That was found on 2026-08-14 while writing tests for the plugin, by
reading the two files side by side — no gate compared them, because no gate read `module.xml` at
all.

Measuring it turned one finding into ninety-six. Across the estate, 49 module.xml sequences name a
module the package's own PHP references and whose package it does not require, and another 47
Magento modules are referenced in PHP without being either sequenced or required. Almost every
Nebula manifest declares `magento/framework` and nothing else, then uses `Magento\Backend\...`,
`Magento\Catalog\...`, `Magento\Sales\...` freely.

WHY IT HAS NEVER BROKEN, AND WHEN IT WILL

Nothing has failed because nothing installs these packages on their own. Every store that runs
Nebula got its Magento modules from `magento/product-community-edition`, which requires all of
them, so an undeclared dependency is always satisfied by accident.

That stops being true the moment the metapackage conversion (P1-G3) ships and the 25 module
packages become individually installable. A package that uses `Magento\PageCache\Model\Config` and
does not require it resolves fine, installs fine, and fatals the first time the class is loaded —
on a store that installed exactly what the manifest asked for.

WHAT IT CHECKS

The narrow, structural version of the contract, so it reports dependencies rather than opinions:

    a module sequenced in etc/module.xml, whose classes the package's own PHP references,
    must be in the package's `require` (or, for a deliberate soft dependency, `suggest`).

Sequence alone is not enough to demand a require. `Qoliber_NebulaMenu` sequences twenty Magento
modules purely to load its menu entries after theirs, and touches none of their code; requiring all
twenty would turn a menu tweak into a hard dependency on PayPal. Reference alone is not enough
either — that is the wider set, reported as a count rather than as a failure, because acting on it
is a manifest change across the estate rather than a gate's business.

The module -> package map is read from the surrounding Magento install rather than derived from the
module name. `Magento_Foo` is usually `magento/module-foo`, but "usually" is how a gate quietly
stops checking half of what it claims to: `PayPal_Braintree` is `paypal/module-braintree-core`, and
nothing about the name says so.

THE BASELINE

The 49 pairs that exist today are recorded in `dev-tools/module-sequence-baseline.txt` beside the
consumer, and the gate is green over them. It fails on the fiftieth.

A baseline is the honest shape here. Fixing all 49 is a manifest change across every package in the
estate, with real resolution consequences, and it is the owner's call rather than a side effect of
adding a check. A permanently red gate is one nobody reads, and a gate that waits for the debt to
be paid is a gate that does not run. This one guards against the next one from today.

Usage:  python3 scripts/check_module_sequence.py [workspace-root]
Exit:   0 when nothing new appeared, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

BASELINE = "dev-tools/module-sequence-baseline.txt"

# Test fixtures are expected output for a generator, not shipped modules; they carry their own
# module.xml and composer.json and are deliberately minimal.
EXCLUDED_DIRS = frozenset({"Test", "vendor", "node_modules"})


def module_name(module_xml: Path) -> str | None:
    """The Magento module a module.xml declares."""
    try:
        module = ET.parse(module_xml).getroot().find("{*}module")
    except ET.ParseError:
        return None

    return module.get("name") if module is not None else None


def sequenced_modules(module_xml: Path) -> set[str]:
    try:
        module = ET.parse(module_xml).getroot().find("{*}module")
    except ET.ParseError:
        return set()

    if module is None:
        return set()

    sequence = module.find("{*}sequence")
    if sequence is None:
        return set()

    return {
        name
        for entry in sequence.findall("{*}module")
        if (name := entry.get("name")) is not None
    }


def module_to_package(root: Path) -> dict[str, str]:
    """Map every installed Magento module name to the Composer package that ships it.

    Read from the install rather than derived from the name: `PayPal_Braintree` lives in
    `paypal/module-braintree-core`, and a name-based rule would silently skip it.
    """
    mapping: dict[str, str] = {}

    for module_xml in root.glob("vendor/*/*/etc/module.xml"):
        manifest = module_xml.parent.parent / "composer.json"
        if not manifest.is_file():
            continue

        name = module_name(module_xml)
        if name is None:
            continue

        try:
            package = json.loads(manifest.read_text()).get("name")
        except json.JSONDecodeError:
            continue

        if package:
            mapping[name] = package

    return mapping


def referenced_modules(package_dir: Path, known: dict[str, str]) -> set[str]:
    """Magento modules whose classes this package's own (non-test) PHP names."""
    referenced: set[str] = set()

    for php in package_dir.rglob("*.php"):
        if is_inside(php, package_dir, EXCLUDED_DIRS):
            continue

        source = php.read_text(errors="ignore")
        for segment in re.findall(r"\bMagento\\([A-Za-z0-9]+)\\", source):
            candidate = f"Magento_{segment}"
            if candidate in known:
                referenced.add(candidate)

    return referenced


def owning_manifest(module_dir: Path, root: Path) -> Path | None:
    """The composer.json that ships this module.

    Two layouts, and the first version of this check only handled one. The admin's modules each
    carry their own manifest beside `etc/` (they are split out to per-module mirrors); every Pro
    package has ONE manifest at its repository root covering the module under `code/Vendor/Module/`.
    Looking only beside `etc/` found nothing in every Pro package and reported "0 modules checked,
    0 problems" — which is the failure this estate keeps naming, a gate that asks nothing and
    reports a clean run.
    """
    current = module_dir
    while True:
        if (current / "composer.json").is_file():
            return current / "composer.json"
        if current == root or current.parent == current:
            return None
        current = current.parent


def module_dirs(root: Path) -> list[Path]:
    """Every shipped module directory: one with an etc/module.xml, under some composer package."""
    dirs = []

    for module_xml in sorted(root.rglob("etc/module.xml")):
        if is_inside(module_xml, root, EXCLUDED_DIRS):
            continue
        if owning_manifest(module_xml.parent.parent, root) is not None:
            dirs.append(module_xml.parent.parent)

    return dirs


def baseline_path(root: Path) -> Path:
    """Where the ledger is, which is not always where the question is asked.

    `dev-tools/module-sequence-baseline.txt` is ONE file per repository: it records couplings for
    every module the repository ships, and a per-package copy could not express "this repository is
    at zero" any more than the RequireJS allowlist could. But the runner asks this check package by
    package in a monorepo, so `root` is a package directory, and looking only there found no ledger
    and reported all four of nebula-storefront's recorded couplings as new undeclared dependencies
    (nebula-frontend#237).

    So: the target first, then upwards to the repository. The walk stops at the checkout, found by
    its `.git`, rather than after a fixed number of levels — the two layouts in this estate put a
    module three levels apart, and a count written for one silently misses the other.
    """
    current = root.resolve()

    while True:
        candidate = current / BASELINE
        if candidate.is_file():
            return candidate
        if (current / ".git").exists() or current.parent == current:
            return root / BASELINE
        current = current.parent


def read_baseline(root: Path) -> set[str]:
    path = baseline_path(root)
    if not path.is_file():
        return set()

    return {
        line.strip()
        for line in path.read_text().splitlines()
        if line.strip() and not line.lstrip().startswith("#")
    }


def main(root: Path) -> int:
    magento_root = root
    while magento_root != magento_root.parent and not (magento_root / "vendor/magento").is_dir():
        magento_root = magento_root.parent

    if not (magento_root / "vendor/magento").is_dir():
        print("skip: no surrounding Magento install, so the module map cannot be built.")
        return 0

    known = module_to_package(magento_root)
    if not known:
        print("skip: the Magento install declares no modules; the map would be empty.")
        return 0

    baseline = read_baseline(root)
    undeclared: list[str] = []
    referenced_only = 0
    checked = 0

    for package_dir in module_dirs(root):
        manifest_path = owning_manifest(package_dir, root)
        if manifest_path is None:
            continue

        manifest = json.loads(manifest_path.read_text())
        declared = set(manifest.get("require", {})) | set(manifest.get("suggest", {}))
        own_package = manifest.get("name")

        module_xml = package_dir / "etc/module.xml"
        owner = module_name(module_xml)
        if owner is None:
            continue

        checked += 1
        sequenced = sequenced_modules(module_xml)
        referenced = referenced_modules(package_dir, known)

        for module in sorted(referenced):
            package = known[module]
            if package == own_package or package in declared:
                continue

            if module in sequenced:
                undeclared.append(f"{owner} {module} {package}")
            else:
                referenced_only += 1

    if checked == 0:
        # "Nothing to check" and "checked and fine" are different answers, and only one of them is
        # a pass.
        print("skip: no module.xml under a composer package was found here.")
        return 0

    new = sorted(set(undeclared) - baseline)
    stale = sorted(baseline - set(undeclared))

    if new:
        print("module sequence check FAILED:\n", file=sys.stderr)
        for entry in new:
            owner, module, package = entry.split(" ")
            print(
                f"  {owner} sequences {module} and uses its classes, but does not require "
                f"{package}.",
                file=sys.stderr,
            )
        print(
            f"\nAdd the requirement, or record it in {BASELINE} with the reason.",
            file=sys.stderr,
        )
        return 1

    if stale:
        print("module sequence check FAILED:\n", file=sys.stderr)
        for entry in stale:
            print(f"  {entry} is in the baseline but no longer happens.", file=sys.stderr)
        print(
            f"\nA baseline that outlives its debt hides the next one. Remove these lines.",
            file=sys.stderr,
        )
        return 1

    # One line, because the runner reports a gate by its last line of output and a second line
    # would be the only thing a reader saw.
    wider = (
        f"; {referenced_only} more referenced without being sequenced or required, reported "
        f"rather than gated"
        if referenced_only
        else ""
    )
    print(
        f"module sequences: {checked} module(s) checked, {len(undeclared)} undeclared "
        f"dependency(ies), all baselined{wider}."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
