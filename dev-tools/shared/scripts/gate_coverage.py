#!/usr/bin/env python3
"""Which gates each consumer's CI actually invokes, against which ones exist for it to invoke.

WHY THIS EXISTS

A gate that nothing invokes is not a gate, it is a file. `bin/nebula-gates` exists so that adding a
check means adding a row rather than editing five workflows, and for two consumers that is exactly
what happens: they run `nebula-gates` bare, so every row runs. The third names its gates one by
one, and its own workflow says what follows from that: "Anything added to the runner upstream does
NOT run here until it is named."

Nobody had ever compared the two lists (nebula-dev-tools#34). The first comparison, on 2026-09-19,
found nebula-storefront naming 12 gates out of the 31 that existed at its pin, so 16 gates that could
have answered a question about that repository were never asked one. The estate had been citing
those names as estate-wide coverage all the same, and the same shape had already been found four
times over: a repository that ran no PHPStan behind four green checks, a cs-fixer half that ran
nowhere, ten gates skipping on every bare checkout, a phpstan leg believed broken on a misread.

WHAT IT READS, AND WHAT IT CANNOT SEE

Workflow files and pin files on disk, plus this checkout's git history for what `GATES` held at
each pin. That answers INVOKED versus AVAILABLE exactly, because both are text.

It does NOT answer what a gate then DID. A gate can be invoked and skip — no Magento install, no
baseline file, no sibling checkouts — and a skip is not a pass. The consumer's own CI log prints
that, this cannot, and a coverage report that quietly counted a skip as coverage would be the
failure it was written to find. The rows it prints say `named` and `available`, never `covered`.

It reads. No fetch, no write, no exit code that means "too little coverage": which gates a
repository runs is that repository's decision, and a reporter that failed on it would turn every
consumer's intake into this repository's opinion. Same rule as `pin_drift.py`, for the same reason.

Usage:
    python3 scripts/gate_coverage.py [nebula-dev-tools checkout]

Exit:   0 when it could look, 1 when it could not (no git, not a checkout of this package).
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

PIN_FILE = Path("dev-tools") / "nebula-dev-tools.pin"
HARNESS = Path("dev-tools") / "composer.json"
WORKFLOWS = Path(".github") / "workflows"

NOT_A_CHECKOUT = {".git", "node_modules", "vendor", "dist", ".idea", ".vscode"}

# A gate name is what the runner's own table holds: lowercase, digits and hyphens. Continuation
# lines of a folded `run: >` invocation are lines of nothing but these, which is how the whole
# command is recovered without a YAML parser (this package is stdlib-only by choice).
NAME_ONLY = re.compile(r"^[a-z0-9][a-z0-9-]*(\s+[a-z0-9][a-z0-9-]*)*$")

INVOCATION = re.compile(r"nebula-gates(?P<rest>.*)$")


def git(repo: Path, *args: str) -> tuple[int, str]:
    result = subprocess.run(["git", "-C", str(repo), *args], capture_output=True, text=True)
    return result.returncode, result.stdout.strip()


def pin_of(checkout: Path) -> str | None:
    """The commit a consumer's CI installs, read the way its workflow reads it."""
    try:
        lines = (checkout / PIN_FILE).read_text().splitlines()
    except OSError:
        return None
    for line in lines:
        stripped = line.strip()
        if stripped and not stripped.startswith("#"):
            return stripped
    return None


def gates_at(root: Path, ref: str) -> list[str] | None:
    """The gate names `bin/nebula-gates` held at one revision of this package.

    Read from the runner's own table at that revision rather than from today's, because the
    question is what the consumer's pinned code offers, not what this working copy does.
    """
    code, source = git(root, "show", f"{ref}:bin/nebula-gates")
    if code != 0:
        return None
    table = re.search(r"^GATES: .*?^\}", source, re.S | re.M)
    if table is None:
        return None
    return re.findall(r'^    "([^"]+)": \(', table.group(0), re.M)


def invocations(consumer: Path) -> list[tuple[Path, list[str]]]:
    """Every `nebula-gates` call in this consumer's workflows, with the names it passes.

    An empty name list is the bare call, which runs every gate the runner has. That distinction is
    the whole report: bare means a new gate arrives with the next pin bump, named means it does
    not arrive until somebody edits the workflow.
    """
    found: list[tuple[Path, list[str]]] = []
    for workflow in sorted((consumer / WORKFLOWS).glob("*.y*ml")):
        lines = workflow.read_text().splitlines()
        for index, line in enumerate(lines):
            if line.lstrip().startswith("#"):
                continue
            match = INVOCATION.search(line)
            if not match:
                continue
            names = [
                word for word in match.group("rest").split()
                if not word.startswith("-")
            ]
            for following in lines[index + 1:]:
                stripped = following.strip()
                if not stripped or stripped.startswith("#") or not NAME_ONLY.match(stripped):
                    break
                names.extend(stripped.split())
            found.append((workflow.relative_to(consumer), names))
    return found


def selected_by(names: list[str], available: list[str]) -> set[str]:
    """Which gates those names select, by the runner's own substring rule.

    `nebula-gates manifests` selects `manifests` AND `manifests-selftest`, deliberately. A report
    that matched exactly would under-count every consumer, and one that ignored the rule would
    miss that a name can select more than the person who wrote it meant.
    """
    if not names:
        return set(available)
    return {gate for gate in available if any(name in gate for name in names)}


def report(root: Path, consumer: Path) -> None:
    calls = invocations(consumer)
    pin = pin_of(consumer)

    if not calls:
        print(f"{consumer.name}: no workflow calls nebula-gates, so no gate runs in its CI.")
        print()
        return

    if pin is None:
        print(f"{consumer.name}: no pin file, so its CI resolves dev-main HEAD on every run.")
        available = gates_at(root, "HEAD") or []
        reference = "this working copy"
    else:
        available = gates_at(root, pin) or []
        reference = f"its pin {pin[:8]}"
        if not available:
            print(
                f"{consumer.name}: pinned to {pin[:8]}, which this checkout cannot read. Either it "
                f"has never been fetched here, or the pin names something that was rewritten."
            )
            print()
            return
        print(f"{consumer.name}: pinned to {pin[:8]}, which offers {len(available)} gate(s).")

    named: set[str] = set()
    for workflow, names in calls:
        how = "every gate the runner has" if not names else f"{len(names)} name(s)"
        print(f"  {workflow}: {how}")
        named |= selected_by(names, available)

    unnamed = [gate for gate in available if gate not in named]
    print(f"  {len(named)} of {len(available)} gate(s) at {reference} are named by a workflow.")
    if unnamed:
        print(f"  never invoked here ({len(unnamed)}): {', '.join(unnamed)}")

    # A name that selects nothing is silent in the runner: it errors only when NO name matches, so
    # one stale name among twelve good ones costs a gate and says so nowhere.
    for workflow, names in calls:
        dead = [name for name in names if not any(name in gate for gate in available)]
        if dead:
            print(
                f"  {workflow} names {', '.join(dead)}, which no gate at {reference} matches. The "
                f"runner ignores an unmatched name when others match, so this is silent."
            )
    print()


def main(argv: list[str]) -> int:
    root = Path(argv[0] if argv else ".").resolve()

    if git(root, "rev-parse", "--git-dir")[0] != 0:
        print(f"{root} is not a git checkout, so no pin can be resolved against it", file=sys.stderr)
        return 1
    if not (root / "bin" / "nebula-gates").is_file():
        print(
            f"{root} is not a nebula-dev-tools checkout (no bin/nebula-gates). Pass the path to one.",
            file=sys.stderr,
        )
        return 1

    consumers = [
        entry
        for entry in sorted(root.parent.iterdir())
        if entry.is_dir() and entry != root and entry.name not in NOT_A_CHECKOUT
        and not entry.name.startswith(".")
        and ((entry / PIN_FILE).is_file() or (entry / HARNESS).is_file())
    ]

    print("gate coverage: which gates each consumer's workflows name, against what its pin offers")
    print()

    if not consumers:
        print(f"no consumer checkout beside {root.name}, so nothing here has workflows to read.")
        print("skip: no consumer is on disk, so coverage could not be compared.")
        return 0

    for consumer in consumers:
        report(root, consumer)

    print(
        f"{len(consumers)} consumer(s) on disk. This reads only, and it answers INVOKED, not "
        f"covered: an invoked gate can still skip, and the consumer's own CI log is the only "
        f"place that says whether it did."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
