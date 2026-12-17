#!/usr/bin/env python3
"""The inert-buttons gate finds its Magento tree the way it documents, and says so when it cannot.

WHY THIS EXISTS
The gate reads core's Blocks under a Magento `vendor/`. It finds that tree through
`NEBULA_MAGENTO_ROOT` or by walking up to an install. A variable that is set but names the wrong
path must fail loudly: falling through to the walk-up turned it into a skip that blamed a missing
variable, and a skip in CI reads as nothing wrong.

Fixtures in a temporary directory, which has no Magento install above it.

Usage:  python3 scripts/selftest_inert_buttons.py
Exit:   0 when the gate answers as documented, 1 otherwise.
"""
from __future__ import annotations

import os
import subprocess
import sys
import tempfile
from pathlib import Path

CHECK = Path(__file__).resolve().parent / "check_inert_buttons.py"
TEMPLATE = "design/adminhtml/Nebula/backend/Magento_Backend/templates/widget/button.phtml"

failures: list[str] = []


def run(root: Path, magento_root: str | None) -> subprocess.CompletedProcess[str]:
    """Run the gate on `root` with NEBULA_MAGENTO_ROOT set to `magento_root`, or unset when None."""
    env = {k: v for k, v in os.environ.items() if k != "NEBULA_MAGENTO_ROOT"}
    if magento_root is not None:
        env["NEBULA_MAGENTO_ROOT"] = magento_root
    return subprocess.run([sys.executable, str(CHECK), str(root)], capture_output=True, text=True, env=env)


def expect(name: str, ok: bool, done: subprocess.CompletedProcess[str]) -> None:
    if not ok:
        failures.append(f"{name}: exit {done.returncode}, stdout {done.stdout.strip()!r}, stderr {done.stderr.strip()!r}")


with tempfile.TemporaryDirectory() as tmp:
    base = Path(tmp)
    repo = base / "repo"
    (repo / TEMPLATE).parent.mkdir(parents=True)
    (repo / TEMPLATE).write_text("<button></button>\n")
    (repo / "dev-tools").mkdir()
    (repo / "dev-tools/inert-buttons-baseline.txt").write_text("# baseline: 0\n")
    magento = base / "magento"
    (magento / "vendor/magento").mkdir(parents=True)
    wrong = base / "not-magento"
    wrong.mkdir()

    done = run(repo, str(wrong))
    expect("a set but wrong NEBULA_MAGENTO_ROOT fails and names the path",
           done.returncode == 1 and str(wrong) in done.stderr, done)

    done = run(repo, None)
    expect("no variable and no install is a skip",
           done.returncode == 0 and done.stdout.startswith("skip:"), done)

    done = run(repo, str(magento))
    expect("a Magento tree named by the variable is read, not skipped",
           done.returncode == 0 and not done.stdout.startswith("skip:"), done)

for failure in failures:
    print(f"FAIL {failure}", file=sys.stderr)
print(f"inert-buttons selftest: 3 case(s), {len(failures)} wrong.")
sys.exit(1 if failures else 0)
