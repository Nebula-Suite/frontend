#!/usr/bin/env python3
"""Assemble the estate in a workspace and run the cross-repository gates over it.

    scripts/run_estate_gates.py /path/to/workspace

WHY THIS EXISTS

The manifest gates validate this repository AND every sibling checked out beside it, and a bare
CI checkout has no siblings, so their cross-repository half can only fail on a developer's
laptop (nebula-dev-tools#1). Both halves of nebula-frontend#147 sat on `main` behind exactly
that gap: every repository's CI stayed green while a local gate run, made by a session working
on something unrelated, was the only thing that could see them.

This script closes the gap by construction rather than by convention. It clones every estate
repository side by side into the workspace, places THIS checkout among them as
`nebula-dev-tools`, and runs the sibling-half gates from inside it. The gates discover their
siblings by reading `root.parent`, so side by side is the whole layout contract.

THIS checkout, not a fresh clone of it: a `workflow_dispatch` run on a pull request branch must
exercise the branch's own gate code, or the run proves main and reports it as the branch.

FAILURE IS LOUD, PARTIAL ASSEMBLY IS FAILURE

A clone that fails ends the run, naming the repository. It does NOT continue with the estate
minus one: the gates would hold the manifests to fewer siblings and pass over the difference,
which is precisely the silence-that-reads-as-a-pass this whole programme exists to end. The
same applies to a cloned repository with no composer.json at its root: that is not a smaller
estate, it is the wrong repository.

AUTH

Clones go over HTTPS. When `ESTATE_TOKEN` is set (the workflow sets it from a repository
secret), it is embedded per clone the way the split workflow uses `SPLIT_TOKEN`; when unset,
plain URLs are used and whatever credential helper the machine has does the work, which is how
a developer runs this locally.
"""

from __future__ import annotations

import os
import shutil
import subprocess
import sys
from pathlib import Path

# Every Nebula-Suite repository whose root carries a composer.json, which is what the manifest
# gates treat as a sibling. Enumerated rather than discovered: an unattended run that discovers
# its own scope can silently narrow it, and a new estate repository should be a reviewed line
# here rather than an assumption.
SIBLINGS = [
    "nebula-admin",
    "docs-nebula-development",
    "nebula-storefront",
    "nebula-pro",
]

# The sibling-half gates, plus the selftest that pins their behaviour. `manifests` also selects
# `manifests-selftest` in the runner's substring match, deliberately: an estate run against a
# detector that no longer answers correctly on known trees proves nothing.
GATES = ["manifests", "bundle-readme", "version-policy", "mass-actions"]

SELF = Path(__file__).resolve().parent.parent


def clone_url(repository: str) -> str:
    token = os.environ.get("ESTATE_TOKEN", "")
    if token:
        return f"https://x-access-token:{token}@github.com/Nebula-Suite/{repository}.git"
    return f"https://github.com/Nebula-Suite/{repository}.git"


def main(argv: list[str]) -> int:
    if len(argv) != 2:
        print("usage: run_estate_gates.py <workspace>", file=sys.stderr)
        return 2

    workspace = Path(argv[1]).resolve()
    if workspace.exists() and any(workspace.iterdir()):
        print(f"error: workspace {workspace} exists and is not empty", file=sys.stderr)
        return 2
    workspace.mkdir(parents=True, exist_ok=True)

    for repository in SIBLINGS:
        result = subprocess.run(
            ["git", "clone", "--depth", "1", "--quiet", clone_url(repository),
             str(workspace / repository)],
            capture_output=True,
            text=True,
        )
        if result.returncode != 0:
            # The token never reaches the log: git itself is quiet above, and the URL is not
            # echoed here.
            print(f"error: could not clone Nebula-Suite/{repository}; the estate could not be "
                  f"assembled, so nothing was checked.", file=sys.stderr)
            print(result.stderr.replace(os.environ.get("ESTATE_TOKEN", "\x00"), "***"),
                  file=sys.stderr)
            return 1
        if not (workspace / repository / "composer.json").is_file():
            print(f"error: Nebula-Suite/{repository} cloned without a root composer.json; that is "
                  f"the wrong repository, not a smaller estate.", file=sys.stderr)
            return 1

    here = workspace / "nebula-dev-tools"
    shutil.copytree(SELF, here, ignore=shutil.ignore_patterns(".git"))

    print(f"estate assembled: {len(SIBLINGS) + 1} repositories in {workspace}", flush=True)
    result = subprocess.run(
        [sys.executable, str(here / "bin" / "nebula-gates"), *GATES],
        cwd=here,
    )
    return result.returncode


if __name__ == "__main__":
    sys.exit(main(sys.argv))
