#!/usr/bin/env python3
"""Assert that every module in this package is either registered or knowingly not.

`registration.php` is `require_once`'d by Composer's autoloader, so it runs on
every install of every site using the package. A module missing from that list
does not error: it is simply absent, its layout never loads, its plugins never
fire, and the pages it owns quietly fall back to core. FABLE P0-1 and the
NebulaUser gap were both this, found by a person noticing a page looked wrong.

Two modules are deliberately unregistered, and a check that failed on them would
be turned off within a week. So the contract is not "everything is registered",
it is "every module is registered OR listed below with a reason". Adding a
module means making that choice explicitly, which is the only part a reviewer
cannot infer from the diff.

Usage:  python3 scripts/check_registration.py [package-root]
Exit:   0 all accounted for, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

# (vendor, module) -> (the package that owns it, why it is not in registration.php)
#
# THE OWNER IS PART OF THE ENTRY, and not decoration. This list is shared by every repository that
# installs the gates, but each exclusion is a fact about ONE of them. The staleness rule below —
# "listed here but no longer on disk" — is therefore only answerable where the module would be, and
# until 2026-08-17 it was asked everywhere: a bare clone of any Pro package failed this gate by
# not being the admin repository.
DELIBERATELY_UNREGISTERED = {
    ("Nebula", "CrudFixture"): (
        "nebula/admin",
        "Not a product module. It is generator output, committed so the CRUD "
        "generator's integration tests have something real to assert against "
        "(code/Nebula/CrudGenerator/Test/Integration/README.md).",
    ),
}


def package_name(root: Path) -> str:
    """The composer name of the repository being checked, or '' if it has no manifest."""
    manifest = root / "composer.json"
    if not manifest.is_file():
        return ""

    try:
        return json.loads(manifest.read_text()).get("name", "")
    except json.JSONDecodeError:
        # Not this check's question — check_composer_manifests.py fails on a malformed manifest,
        # and two gates reporting the same broken file says nothing the first one did not.
        return ""


def main(root: Path) -> int:
    registration = root / "registration.php"
    if not registration.is_file():
        print(f"error: {registration} not found", file=sys.stderr)
        return 1

    # Every vendor under code/, not just Qoliber. The package absorbed the passkey and
    # theme-switcher modules on 2026-08-11 and they live under code/Siteation/; a check
    # hardcoded to one vendor would have declared the estate clean while the two newest
    # modules in it were unexamined, which is the exact failure this script exists to catch.
    text = registration.read_text()
    listed = set(re.findall(r"code/(\w+)/(\w+)/registration\.php", text))

    code_dir = root / "code"

    # A self-registering component has no `code/` and no list. This check's question — "is
    # everything on disk named in the root registration.php" — is about a LOADER drifting from the
    # modules beside it, and in this layout there is no loader and nothing to drift from: the file
    # registers the directory it sits in, so the component is registered by construction.
    #
    # Saying so is not the same as skipping. Iterating a `code/` that does not exist used to raise
    # FileNotFoundError and the runner reported the traceback as a FAIL, which is an honest
    # direction and still the wrong answer (#45). What follows states which invariant was checked
    # and why the other one cannot apply here, so a reader can tell this from a check that ran and
    # found nothing.
    if not code_dir.is_dir():
        registers = re.search(
            r"ComponentRegistrar::register\s*\(\s*(?:\\?[\w\\]*\\)?ComponentRegistrar::(MODULE|THEME)\s*,\s*"
            r"[\'\"]([^\'\"]+)[\'\"]",
            text,
            re.S,
        )
        if not registers:
            print(
                f"error: {registration} has no code/ directory beside it and does not register "
                "itself either, so this check cannot tell what it is meant to register.",
                file=sys.stderr,
            )
            return 1

        kind, name = registers.group(1), registers.group(2)
        print(
            f"registration: {root.name} registers itself as {kind.lower()} {name} and carries no "
            "code/, so there is no loader to drift from."
        )
        return 0

    on_disk = {
        (vendor.name, d.name)
        for vendor in code_dir.iterdir() if vendor.is_dir()
        for d in vendor.iterdir()
        if d.is_dir() and (d / "registration.php").is_file()
    }

    problems = []

    for vendor, module in sorted(on_disk - listed - set(DELIBERATELY_UNREGISTERED)):
        problems.append(
            f"  {vendor}_{module}: has registration.php but is not in the root "
            f"registration.php. Add it, or add it to DELIBERATELY_UNREGISTERED "
            f"in this script with the reason."
        )

    for vendor, module in sorted(listed - on_disk):
        problems.append(
            f"  {vendor}_{module}: listed in registration.php but has no "
            f"code/{vendor}/{module}/registration.php. A stale entry here fatals "
            f"every install at autoload time."
        )

    # An exclusion that no longer matches a real module is stale documentation
    # about a decision nobody has to make any more — but only the package that owns the module can
    # say that. Everywhere else the module is absent because it was never here.
    package = package_name(root)
    for vendor, module in sorted(set(DELIBERATELY_UNREGISTERED) - on_disk):
        if DELIBERATELY_UNREGISTERED[(vendor, module)][0] != package:
            continue

        problems.append(
            f"  {vendor}_{module}: listed as deliberately unregistered but no "
            f"longer exists. Remove it from DELIBERATELY_UNREGISTERED."
        )

    for vendor, module in sorted(set(DELIBERATELY_UNREGISTERED) & listed):
        problems.append(
            f"  {vendor}_{module}: is registered *and* listed as deliberately "
            f"unregistered. One of the two is wrong."
        )

    if problems:
        print("registration.php parity check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        return 1

    # This repository's own exclusions, not the shared list's — a Pro package reporting the admin's
    # one exclusion would be reporting a decision it has no part in.
    mine = sorted(key for key, (owner, _) in DELIBERATELY_UNREGISTERED.items() if owner == package)
    excluded = ", ".join(f"{v}_{m}" for v, m in mine) or "none"
    vendors = ", ".join(sorted({v for v, _ in on_disk}))
    print(
        f"registration.php parity: {len(listed)} module(s) registered across "
        f"{{{vendors}}}, {len(mine)} deliberately excluded ({excluded})."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
