#!/usr/bin/env python3
"""How far behind each consumer's pinned nebula-dev-tools is, and what is waiting for it.

WHY THIS EXISTS

Every consumer pins this package. `dev-tools/nebula-dev-tools.pin` names the commit its CI installs:

    PIN="$(grep -vE '^\\s*#|^\\s*$' dev-tools/nebula-dev-tools.pin | head -1)"
    composer require --working-dir=dev-tools --no-update "qoliber/nebula-dev-tools:dev-main#${PIN}"

The pin was added for #25, after a merge here put estate-wide app-css red between a gate change and
the consumer regeneration it needed. Intake became deliberate, and the file's own docblock accepts
drift as the price: "A stale pin is visible in this file's blame".

Blame is visible to somebody who already suspects. Nothing made drift visible to somebody who did
not, and on 2026-09-19 that cost a night's worth of wrong belief: two gate rows merged here were
reported as live in every consumer's next run, a consumer's green CI was cited as having witnessed
one of them, and neither was true. Nebula-Admin was five merges behind, the other two three. The
tell was a summary line in the wrong FORMAT, noticed by luck.

So this answers the question in one command rather than four CI logs.

WHAT IT DOES NOT DO

It reads. It does not fetch, write, bump a pin or open anything, and it is not a gate: there is no
`nebula-gates` row and no exit code that means "too far behind". Drift is a design cost, and a
reporter that failed on it would turn every consumer's intake schedule into this repository's
opinion.

WHICH REF THE DISTANCE IS AGAINST, AND WHY IT IS PRINTED

Against `origin/main` when it resolves, else the local `main`, and the answer names the ref, its
commit and its date every time. Because no fetch happens, a stale checkout reports LESS drift than
exists, which is the same shape as the trap above: an answer that looks better than the truth reads
as reassurance. When the local `main` and `origin/main` disagree, both are printed.

Usage:
    python3 scripts/pin_drift.py [nebula-dev-tools checkout]

Exit:   0 when it could look, 1 when it could not (no git, not a checkout of this package).
"""

from __future__ import annotations

import subprocess
import sys
from pathlib import Path

PIN_FILE = Path("dev-tools") / "nebula-dev-tools.pin"

# A consumer with a tool harness but no pin file resolves `dev-main` HEAD on every run, which is
# what every consumer used to do. Worth naming rather than skipping: it is the state the estate
# believed it was in.
HARNESS = Path("dev-tools") / "composer.json"

NOT_A_CHECKOUT = {".git", "node_modules", "vendor", "dist", ".idea", ".vscode"}


def git(repo: Path, *args: str) -> tuple[int, str]:
    result = subprocess.run(
        ["git", "-C", str(repo), *args], capture_output=True, text=True
    )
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


def describe(repo: Path, ref: str) -> str:
    code, out = git(repo, "show", "-s", "--format=%h %cs %s", ref)
    return out if code == 0 else ""


def reference(repo: Path, problems: list[str]) -> tuple[str, str] | None:
    """The ref to measure against, plus a note when the checkout's own view is split."""
    resolvable = [r for r in ("origin/main", "main") if git(repo, "rev-parse", "--verify", r)[0] == 0]
    if not resolvable:
        problems.append("neither origin/main nor main resolves here, so there is nothing to measure against")
        return None

    ref = resolvable[0]
    note = ""
    if len(resolvable) == 2:
        ahead = git(repo, "rev-list", "--count", "main..origin/main")[1] or "0"
        behind = git(repo, "rev-list", "--count", "origin/main..main")[1] or "0"
        if ahead != "0" or behind != "0":
            note = (
                f"this checkout's main is {behind} ahead and {ahead} behind origin/main, and no "
                f"fetch happened, so origin/main is only as fresh as the last one"
            )
    return ref, note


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

    problems: list[str] = []
    chosen = reference(root, problems)
    if chosen is None:
        print("\n".join(problems), file=sys.stderr)
        return 1
    ref, note = chosen

    print(f"nebula-dev-tools pin drift, measured against {ref} = {describe(root, ref)}")
    if note:
        print(f"  note: {note}")
    print()

    consumers = [
        entry
        for entry in sorted(root.parent.iterdir())
        if entry.is_dir() and entry != root and entry.name not in NOT_A_CHECKOUT
        and not entry.name.startswith(".")
        and ((entry / PIN_FILE).is_file() or (entry / HARNESS).is_file())
    ]

    if not consumers:
        print(f"no consumer checkout beside {root.name}, so nothing here has a pin to be behind.")
        print("skip: no consumer is on disk, so drift could not be measured.")
        return 0

    for consumer in consumers:
        pin = pin_of(consumer)

        if pin is None:
            print(f"{consumer.name}: no pin file, so its CI resolves dev-main HEAD on every run.")
            print()
            continue

        if git(root, "cat-file", "-e", f"{pin}^{{commit}}")[0] != 0:
            print(
                f"{consumer.name}: pinned to {pin[:8]}, which is not a commit in this checkout. "
                f"Either it has never been fetched here, or the pin names something that was "
                f"rewritten."
            )
            print()
            continue

        if git(root, "merge-base", "--is-ancestor", pin, ref)[0] != 0:
            print(
                f"{consumer.name}: pinned to {describe(root, pin)}, which is NOT an ancestor of "
                f"{ref}. Its CI is running something that is not on the release line."
            )
            print()
            continue

        # The same revision range for the count and the list, deliberately: a count that does
        # not match the titles under it is the kind of disagreement nobody reconciles, they just
        # stop trusting the tool.
        code, waiting = git(root, "log", "--oneline", f"{pin}..{ref}")
        merges = git(root, "rev-list", "--count", f"{pin}..{ref}")[1] or "0"
        print(f"{consumer.name}: pinned to {describe(root, pin)}")
        if merges == "0":
            print("  up to date with the release line.")
        else:
            print(f"  {merges} commit(s) behind {ref}. Waiting for its next bump:")
            for line in (waiting.splitlines() if waiting else []):
                print(f"    {line}")
            print(
                f"  A bump takes all {merges} at once, so whoever bumps owns whatever arrives "
                f"with the one they wanted."
            )
        print()

    behind = sum(
        1
        for c in consumers
        if (p := pin_of(c)) and git(root, "rev-list", "--count", f"{p}..{ref}")[1] not in ("", "0")
    )
    print(
        f"{len(consumers)} consumer(s) on disk, {behind} behind {ref}. "
        f"This reads only: no fetch, no write, and no exit code means 'too far behind'."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
