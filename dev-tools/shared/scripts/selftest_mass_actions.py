#!/usr/bin/env python3
"""The mass-action contract check answers correctly on trees whose answer is known.

WHY THIS EXISTS

`check_mass_actions.py` exists because Nebula-Admin's own MassActionFieldContractTest could
not see a defect in another repository (nebula-pro's Menu Manager read `selected` while its
grid posted `ids[]`, inert on every install, Nebula-Admin#152). A cross-repository check earns
its keep only if it is itself pinned by inputs whose answer is known: the defect shape it must
catch, the two contract-satisfying shapes it must pass, both module layouts it must discover
across, and the ancestor resolution that a family of mass actions depends on. A discovery check
that finds nothing looks exactly like one that finds only clean controllers.

Fixtures rather than real repositories on purpose, the same reason the manifest selftest gives:
a real tree pinned here fails the day someone improves it.

Usage:  python3 scripts/selftest_mass_actions.py
Exit:   0 when the check answers as documented, 1 otherwise.
"""

from __future__ import annotations

import os
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
CHECK = HERE / "check_mass_actions.py"

failures: list[str] = []


def build(root: Path, files: dict[str, str]) -> None:
    for relative, content in files.items():
        path = root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)


def run_against(tree: Path) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        [sys.executable, str(CHECK), str(tree)],
        capture_output=True, text=True, check=False,
    )


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def definition(url: str, field: str | None = None) -> str:
    action = f'{{"url": "{url}"' + (f', "field": "{field}"' if field else "") + "}"
    return '{"settings": {"massActions": [' + action + "]}}\n"


def controller(reads: str, extends: str | None = None) -> str:
    head = f"class MassDelete extends \\{extends}" if extends else "class MassDelete"
    return (
        "<?php\n" + head + "\n{\n"
        "    public function execute()\n    {\n"
        f"        $ids = $this->getRequest()->getParam('{reads}');\n"
        "    }\n}\n"
    )


def as_estate_checkout(tree: Path) -> None:
    """Give `tree` a Siteation origin, because the sweep now asks whether a sibling is ours.

    Since nebula-dev-tools#48 a sibling is swept when its git origin points at the estate's org,
    not when it merely carries a `composer.json`. A fixture standing in for an estate repository
    therefore has to look like one. Without this the sweep correctly finds nothing and every case
    below passes for the wrong reason, which is the failure the change itself is about.
    """
    env = {**os.environ, "GIT_CONFIG_GLOBAL": "/dev/null", "GIT_CONFIG_SYSTEM": "/dev/null"}
    subprocess.run(["git", "init", "-q"], cwd=tree, env=env, check=True, capture_output=True)
    subprocess.run(["git", "remote", "add", "origin", "git@github.com:Siteation/fixture.git"],
                   cwd=tree, env=env, check=True, capture_output=True)


# A workspace holds the repository the check stands in plus its siblings under the same parent.
# Each case is one sibling repo beside a bare `standing` repo, so trees_under discovers it.
def case(name: str, files: dict[str, str], *, expect_exit: int, expect_in_stdout: str | None = None,
         expect_in_stderr: str | None = None) -> None:
    with tempfile.TemporaryDirectory() as tmp:
        workspace = Path(tmp)
        (workspace / "standing" / "composer.json").parent.mkdir(parents=True)
        (workspace / "standing" / "composer.json").write_text("{}\n")
        build(workspace / "sibling", {"composer.json": "{}\n", **files})
        as_estate_checkout(workspace / "sibling")
        result = run_against(workspace / "standing")
        expect(f"{name}: exit", result.returncode, expect_exit)
        if expect_in_stdout is not None:
            expect(f"{name}: stdout carries {expect_in_stdout!r}",
                   expect_in_stdout in result.stdout, True)
        if expect_in_stderr is not None:
            expect(f"{name}: stderr carries {expect_in_stderr!r}",
                   expect_in_stderr in result.stderr, True)


PKG = "code/Siteation/Widget"

# THE PIN, Nebula-Admin#152: a controller reading only `selected` under a definition with no
# declared field. Menu Manager's exact shape. Must fail.
case(
    "a controller reading only selected is the defect",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("nebula_widget/thing/massDelete"),
        f"{PKG}/Controller/Adminhtml/Thing/MassDelete.php": controller("selected"),
    },
    expect_exit=1,
    expect_in_stderr="inert",
)

# The estate contract: ids with the selected fallback. Must pass.
case(
    "ids with the selected fallback passes",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("nebula_widget/thing/massDelete"),
        f"{PKG}/Controller/Adminhtml/Thing/MassDelete.php":
            "<?php\nclass MassDelete\n{\n    public function execute()\n    {\n"
            "        $ids = $this->getRequest()->getParam('ids') ?? $this->getRequest()->getParam('selected');\n"
            "    }\n}\n",
    },
    expect_exit=0,
    expect_in_stdout="reads it",
)

# ids alone passes: the grid default, nothing declares otherwise.
case(
    "ids alone passes",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("nebula_widget/thing/massDelete"),
        f"{PKG}/Controller/Adminhtml/Thing/MassDelete.php": controller("ids"),
    },
    expect_exit=0,
    expect_in_stdout="reads it",
)

# The contract is read in an abstract ancestor, not the leaf: the family shape the Admin test
# had to learn. The leaf reads nothing; the parent reads ids. Must pass.
case(
    "the field read in an estate ancestor is found",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("nebula_widget/thing/massDelete"),
        f"{PKG}/Controller/Adminhtml/Thing/MassDelete.php":
            "<?php\nclass MassDelete extends \\Vendor\\Module\\AbstractMassAction\n{\n"
            "    protected function applyTo($x) {}\n}\n",
        f"{PKG}/Controller/Adminhtml/AbstractMassAction.php":
            "<?php\nclass AbstractMassAction\n{\n    public function execute()\n    {\n"
            "        $ids = $this->getRequest()->getParam('ids');\n    }\n}\n",
    },
    expect_exit=0,
    expect_in_stdout="reads it",
)

# The packages/<pkg>/code/<V>/<M> layout is discovered too, not only code/<V>/<M>.
case(
    "the packages layout is discovered",
    {
        "packages/module-widget/code/Siteation/Widget/view/adminhtml/grid/listing.json":
            definition("nebula_widget/thing/massDelete"),
        "packages/module-widget/code/Siteation/Widget/Controller/Adminhtml/Thing/MassDelete.php":
            controller("selected"),
    },
    expect_exit=1,
    expect_in_stderr="inert",
)

# A URL resolving to no estate controller is a foreign contract: skipped, not failed.
case(
    "a foreign controller url is skipped not failed",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("review/product/massDelete"),
    },
    expect_exit=0,
    expect_in_stdout="foreign contract",
)

# A declared field other than ids must be the one the controller reads.
case(
    "a declared non-ids field must be read",
    {
        f"{PKG}/view/adminhtml/grid/listing.json": definition("nebula_widget/thing/massDelete", "reviews"),
        f"{PKG}/Controller/Adminhtml/Thing/MassDelete.php": controller("ids"),
    },
    expect_exit=1,
    expect_in_stderr="inert",
)

# No siblings: the check runs on the standing repo alone and says the sibling half did not run.
with tempfile.TemporaryDirectory() as tmp:
    lonely = Path(tmp) / "only"
    (lonely / "composer.json").parent.mkdir(parents=True)
    (lonely / "composer.json").write_text("{}\n")
    result = run_against(lonely)
    expect("no siblings: exit 0", result.returncode, 0)
    expect("no siblings: the notice is present", "could not check the siblings" in result.stdout, True)

cases = 8
print(f"mass-action selftest: {cases} known-answer case(s) agree with the check.")

if failures:
    print("mass-action selftest FAILED:", file=sys.stderr)
    for failure in failures:
        print(failure, file=sys.stderr)
    sys.exit(1)
