#!/usr/bin/env python3
"""The gate runner asks the right roots, and says which ones answered.

WHY THIS EXISTS

`bin/nebula-gates` decides, for every gate, WHICH roots get asked. Nothing ever asked that
decision a question whose answer was known, and it was wrong for a repository: a sweep ran from
`packages[0]`, so alphabetical order picked the package that answered for the whole repository.
In nebula-storefront the first-sorting package is `magento2-base-layout-reset`, a plain PHP library
that ships no module, so `a11y`, `form-labels`, `definition-routes` and `xml-schemas` all reported
"no module code — the question does not apply in any package" about a checkout holding eleven
modules and seventeen swept packages (nebula-dev-tools#37).

Nothing failed. The summary said `4 skipped`, which is honest about the skip and silent about the
repository being fully sweepable, and a skip does not fail a run. The estate's own rule is that a
skip is not a pass; this is the case where a skip was not even a skip.

WHAT IT ASSERTS

Target selection, against fixture trees whose answer is known, with the gate scripts replaced by
a probe that records every root it was invoked with. The probe is the point: the runner's printed
line is its claim about what it did, and the log is what it did.

  * a sweep whose first-sorting package cannot answer is asked of the first package that CAN,
    and the row names it — this is #37 itself, and it fails on the runner as it stood;
  * a sweep runs ONCE when several packages could answer it, which is the property the
    `packages[:1]` slice was there to hold: running a sweep per package took a Nebula Pro run
    from seconds past twenty minutes, and that regression must not come back with this fix;
  * a sweep skips when NO package can answer, and the message is then true;
  * a per-package gate is still asked of every package that applies, which is what distinguishes
    the two lists in the first place;
  * a repository that is not a monorepo is still asked at its root;
  * a gate named in `--local-only` is never invoked, prints the plain local-only line, and counts
    as local-only rather than skipped; a name that is no gate is refused.

Fixtures rather than real repositories, for the reason `selftest_bootstrap.py` gives: a real tree
pinned here fails the day somebody improves it, which trains people to edit the expectation.

Usage:  python3 scripts/selftest_gate_runner.py
Exit:   0 when the runner asks as documented, 1 otherwise.
"""

from __future__ import annotations

import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent

# One sweep and one per-package gate, both of which need module code to apply. `form-labels` is in
# SWEEPS, `templates` is not, and that is the only difference the runner should show.
SWEEP = "form-labels"
PER_PACKAGE = "templates"
WHOLE_REPO = "utilities"

ANSI = re.compile(r"\033\[[0-9;]*m")

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}\n      got:  {got!r}\n      want: {want!r}")


def probe_checkout(where: Path) -> Path:
    """A nebula-dev-tools checkout whose gate scripts record the root they were asked about.

    The runner under test is the real file; only the scripts it shells out to are replaced, so
    what is measured is the runner's choice of target and nothing else.
    """
    (where / "bin").mkdir(parents=True)
    (where / "scripts").mkdir()
    shutil.copy(REPO / "bin" / "nebula-gates", where / "bin" / "nebula-gates")
    shutil.copy(REPO / "scripts" / "nebula_packages.py", where / "scripts" / "nebula_packages.py")

    probe = (
        "#!/usr/bin/env python3\n"
        "import json, os, sys\n"
        "from pathlib import Path\n"
        "log = Path(os.environ['GATE_PROBE_LOG'])\n"
        "entries = json.loads(log.read_text()) if log.exists() else []\n"
        "entries.append({'script': Path(__file__).name, 'root': sys.argv[1]})\n"
        "log.write_text(json.dumps(entries))\n"
        "print('probe answered')\n"
    )
    for gate in (SWEEP, PER_PACKAGE, WHOLE_REPO):
        script = where / "scripts" / gate_script(gate)
        script.write_text(probe)
    return where / "bin" / "nebula-gates"


def gate_script(gate: str) -> str:
    """The script name the runner's own GATES table maps this gate to.

    Read from the runner rather than written down here: a table this selftest duplicates is a
    table that can disagree with the one that runs.
    """
    table = re.search(r"^GATES: .*?^\}", (REPO / "bin" / "nebula-gates").read_text(),
                      re.S | re.M).group(0)
    entry = re.search(rf'^    "{re.escape(gate)}": \(\n        "([^"]+)"', table, re.M)
    if not entry:
        sys.exit(f"selftest is out of date: {gate} is not a gate in bin/nebula-gates")
    return entry.group(1)


def package(root: Path, name: str, *, module: bool) -> None:
    """One package under `packages/`, with or without module code."""
    package_root = root / "packages" / name
    (package_root / "src").mkdir(parents=True)
    (package_root / "composer.json").write_text(json.dumps({"name": f"siteation/{name}"}))
    if module:
        (package_root / "etc").mkdir()
        (package_root / "etc" / "module.xml").write_text(
            '<?xml version="1.0"?><config><module name="Siteation_Probe"/></config>\n')


def repository(where: Path, packages: list[tuple[str, bool]], *, module_at_root: bool = False) -> Path:
    where.mkdir(parents=True)
    (where / "composer.json").write_text(json.dumps({"name": "siteation/fixture"}))
    for name, module in packages:
        package(where, name, module=module)
    if module_at_root:
        (where / "etc").mkdir()
        (where / "etc" / "module.xml").write_text(
            '<?xml version="1.0"?><config><module name="Siteation_Root"/></config>\n')
    return where


def run(runner: Path, tree: Path, gate: str) -> tuple[str, list[dict]]:
    """Run one gate over one tree. Returns its line for that gate, and what the probe recorded."""
    log = tree.parent / f"probe-{tree.name}-{gate}.json"
    if log.exists():
        log.unlink()
    result = subprocess.run(
        [sys.executable, str(runner), gate],
        cwd=tree,
        capture_output=True,
        text=True,
        env={**os.environ, "GATE_PROBE_LOG": str(log)},
    )
    plain = ANSI.sub("", result.stdout)
    line = next((ln.strip() for ln in plain.splitlines() if f" {gate} " in f" {ln.strip()} "
                 or ln.strip().split()[1:2] == [gate]), "")
    recorded = json.loads(log.read_text()) if log.exists() else []
    return line, recorded


def asked(recorded: list[dict], tree: Path) -> list[str]:
    """Which roots the probe was invoked with, relative to the tree, in order."""
    return [str(Path(entry["root"]).resolve().relative_to(tree.resolve()))
            for entry in recorded]


def main() -> int:
    with tempfile.TemporaryDirectory() as temporary:
        work = Path(temporary)
        runner = probe_checkout(work / "dev-tools")

        # #37 itself: the package that sorts first ships no module, a later one does.
        tree = repository(work / "sorts-first-cannot-answer",
                          [("aaa-library", False), ("zzz-module", True)])
        line, recorded = run(runner, tree, SWEEP)
        expect("a sweep is asked of the first package that can answer it",
               asked(recorded, tree), ["packages/zzz-module"])
        expect("and the row is not a skip",
               line.split()[0] if line else "(no row)", "PASS")
        expect("and the row names the package that answered",
               "(swept from packages/zzz-module)" in line, True)

        # The property the slice held, which the fix must not give up.
        tree = repository(work / "several-can-answer",
                          [("aaa-module", True), ("zzz-module", True)])
        _, recorded = run(runner, tree, SWEEP)
        expect("a sweep runs once even when several packages could answer it",
               asked(recorded, tree), ["packages/aaa-module"])

        # A skip that is true.
        tree = repository(work / "none-can-answer",
                          [("aaa-library", False), ("zzz-library", False)])
        line, recorded = run(runner, tree, SWEEP)
        expect("a sweep with no package to answer it invokes nothing",
               asked(recorded, tree), [])
        expect("and says the question does not apply in any package",
               line.split()[0] if line else "(no row)", "SKIP")
        expect("and says so as its reason",
               "does not apply in any package" in line, True)

        # The other half of the distinction.
        tree = repository(work / "per-package",
                          [("aaa-module", True), ("zzz-module", True)])
        _, recorded = run(runner, tree, PER_PACKAGE)
        expect("a per-package gate is asked of every package that applies",
               asked(recorded, tree), ["packages/aaa-module", "packages/zzz-module"])

        # Every repository in the estate but two.
        tree = repository(work / "not-a-monorepo", [], module_at_root=True)
        _, recorded = run(runner, tree, SWEEP)
        expect("a repository that is not a monorepo is asked at its root",
               asked(recorded, tree), ["."])

        # Reads layout.json and the theme from the repository root, so a package is the wrong place to ask.
        tree = repository(work / "whole-repo-gate",
                          [("aaa-module", True), ("zzz-module", True)])
        _, recorded = run(runner, tree, WHOLE_REPO)
        expect("utilities is asked once at the repository root, not per package",
               asked(recorded, tree), ["."])

        tree = repository(work / "local-only", [("aaa-module", True)])
        result = subprocess.run(
            [sys.executable, str(runner), PER_PACKAGE, f"--local-only={SWEEP}"],
            cwd=tree, capture_output=True, text=True,
            env={**os.environ, "GATE_PROBE_LOG": str(work / "local-only.json")},
        )
        plain = ANSI.sub("", result.stdout)
        expect("a local-only gate is never invoked, and a selected one still is",
               [e["script"] for e in json.loads((work / "local-only.json").read_text())],
               [gate_script(PER_PACKAGE)])
        expect("and prints the plain line",
               f"local-only: {SWEEP} needs a Magento install; run it on a dev shop" in plain, True)
        expect("and is counted as local-only, not skipped",
               re.search(r"\b1 local-only\b", plain) is not None and f"SKIP  {SWEEP}" not in plain, True)

        result = subprocess.run(
            [sys.executable, str(runner), "--local-only=no-such-gate"],
            cwd=tree, capture_output=True, text=True,
            env={**os.environ, "GATE_PROBE_LOG": str(work / "typo.json")},
        )
        expect("a local-only name that is no gate is refused", result.returncode, 1)

    print(f"gate runner: {cases} case(s), {len(failures)} wrong.")
    for failure in failures:
        print(f"  FAIL  {failure}")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
