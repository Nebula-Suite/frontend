#!/usr/bin/env python3
"""The OKF validator resolves bundle-root links, and the runner validates the bundle it is told to.

WHY THIS EXISTS

nebula-storefront's knowledge bundle lives in `okf/` and links between its docs from the bundle root
(`/decisions/dev-environment.md`). The validator joined every target onto the linking doc's
directory, so each of those links was checked as a filesystem path and failed: 790 of the 798
errors on nebula-storefront main were links that resolve. And `nebula-gates okf` only ever looked at
`docs/ai/knowledge`, so naming the gate there skipped rather than validated (nebula-dev-tools#79).

WHAT IT ASSERTS

  * a `/` link to a doc that exists is not an error, and the doc it reaches is not an orphan;
  * a `/` link to a doc that does not exist is still an error;
  * relative links keep resolving against the linking doc's directory;
  * `nebula-gates okf --okf-bundle=okf` validates `okf/`, and fails when that bundle is broken;
  * `nebula-gates okf` without the flag still validates `docs/ai/knowledge`.

Usage:  python3 scripts/selftest_okf.py
Exit:   0 when the validator and the runner answer as documented, 1 otherwise.
"""

from __future__ import annotations

import re
import subprocess
import sys
import tempfile
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
VALIDATOR = REPO / "scripts" / "okf_validate.py"
RUNNER = REPO / "bin" / "nebula-gates"

ANSI = re.compile(r"\033\[[0-9;]*m")

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}: expected {want!r}, got {got!r}")


def doc(path: Path, body: str) -> None:
    """One doc carrying every field the validator asks for, so only links can produce findings."""
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(
        "---\ntype: reference\ntitle: t\ntags: [a]\ntimestamp: 2026-10-12\nresource: README.md\n---\n"
        + body + "\n"
    )


def bundle(root: Path, index_body: str) -> Path:
    """A bundle whose index links as told, with `decisions/a.md` linking back relatively."""
    doc(root / "index.md", index_body)
    doc(root / "decisions" / "a.md", "[up](../index.md)")
    return root


def validate(bundle_root: Path) -> tuple[int, str]:
    """Run the validator from the repository root, as the runner does."""
    result = subprocess.run(
        [sys.executable, str(VALIDATOR), str(bundle_root)],
        cwd=bundle_root.parent, capture_output=True, text=True,
    )
    return result.returncode, result.stdout


def gate_row(tree: Path, *flags: str) -> tuple[int, str]:
    """Run the okf gate in a repository. Returns its exit code and its row."""
    result = subprocess.run(
        [sys.executable, str(RUNNER), "okf", *flags],
        cwd=tree, capture_output=True, text=True,
    )
    plain = ANSI.sub("", result.stdout)
    row = next((ln.strip() for ln in plain.splitlines() if ln.strip().split()[1:2] == ["okf"]), "")
    return result.returncode, row


def main() -> int:
    with tempfile.TemporaryDirectory() as temporary:
        work = Path(temporary)

        root = bundle(work / "root-link" / "okf", "[a](/decisions/a.md)")
        (root.parent / "README.md").write_text("x\n")
        code, out = validate(root)
        expect("a `/` link to an existing doc is not an error", "0 error(s)" in out, True)
        expect("and the doc it reaches is not an orphan", "orphan" in out, False)
        expect("and the validator exits 0", code, 0)

        root = bundle(work / "root-link-missing" / "okf", "[a](/decisions/a.md) [b](/decisions/b.md)")
        (root.parent / "README.md").write_text("x\n")
        code, out = validate(root)
        expect("a `/` link to a missing doc is an error",
               "broken link -> /decisions/b.md" in out and "1 error(s)" in out, True)
        expect("and the validator exits 1", code, 1)

        root = bundle(work / "relative" / "okf", "[a](decisions/a.md) [c](decisions/c.md)")
        (root.parent / "README.md").write_text("x\n")
        _, out = validate(root)
        expect("relative links still resolve against the doc's directory",
               "broken link -> decisions/c.md" in out and "1 error(s)" in out, True)

        tree = work / "frontend-like"
        bundle(tree / "okf", "[a](/decisions/a.md)")
        (tree / "README.md").write_text("x\n")
        code, row = gate_row(tree, "--okf-bundle=okf")
        expect("the runner validates the bundle it is given", row.split()[:1], ["PASS"])
        expect("and exits 0", code, 0)

        doc(tree / "okf" / "decisions" / "a.md", "[gone](/nowhere.md)")
        code, row = gate_row(tree, "--okf-bundle=okf")
        expect("the runner fails when the given bundle is broken", (row.split()[:1], code), (["FAIL"], 1))

        code, row = gate_row(tree)
        expect("without the flag the runner does not look at okf/", row.split()[:1], ["SKIP"])

        tree = work / "admin-like"
        bundle(tree / "docs" / "ai" / "knowledge", "[a](decisions/a.md)")
        (tree / "README.md").write_text("x\n")
        doc(tree / "docs" / "ai" / "knowledge" / "decisions" / "a.md", "[gone](missing.md)")
        code, row = gate_row(tree)
        expect("without the flag the runner still validates docs/ai/knowledge",
               (row.split()[:1], code), (["FAIL"], 1))

    print(f"okf: {cases} case(s), {len(failures)} wrong.")
    for failure in failures:
        print(f"  FAIL  {failure}")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
