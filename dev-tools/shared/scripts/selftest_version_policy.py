#!/usr/bin/env python3
"""The version-policy gate answers correctly on trees whose answer is known.

WHY THIS EXISTS

This gate had no known-answer cases at all, and then it grew an exemption. An exemption is the one
change to a gate that cannot be noticed by running it: coverage narrows, everything still passes,
and the output looks the way it did yesterday. That is how this repository lost coverage before
(nebula-dev-tools#1, five gates reporting a skip as a pass), so the exemption arrives with the
cases that hold its edges.

WHAT IT ASSERTS

The rule, in both directions, because a rule that only ever fires one way is half measured: a
member that disagrees fails, a member with no version under a versioned root fails, a member with
a version under an unversioned root fails, and agreement passes.

Then the exemption, at its edges. `dev/examples/` is exempt whether it declares nothing or
declares something else entirely, and it is NAMED in the output, because "reported rather than
silent" is the whole basis on which it was accepted (nebula-dev-tools#28). The exemption is also
narrow: it is the examples path, not everything under `dev/`, and not the generator fixtures under
`Test/` that were already excluded for a different reason.

Usage:  python3 scripts/selftest_version_policy.py
Exit:   0 when the gate answers as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import json
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import check_version_policy as gate  # noqa: E402

failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def build(root: Path, manifests: dict[str, dict[str, str]]) -> Path:
    for relative, manifest in manifests.items():
        path = root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(json.dumps(manifest))
    return root


# (name, manifests, how many problems the gate must report)
CASES: list[tuple[str, dict[str, dict[str, str]], int]] = [
    (
        "a member that agrees with the root",
        {"composer.json": {"version": "1.0.0"}, "code/A/composer.json": {"version": "1.0.0"}},
        0,
    ),
    (
        "a member at a different version",
        {"composer.json": {"version": "1.0.0"}, "code/A/composer.json": {"version": "0.9.0"}},
        1,
    ),
    (
        "a member with no version under a versioned root",
        {"composer.json": {"version": "1.0.0"}, "code/A/composer.json": {"name": "a"}},
        1,
    ),
    (
        "a member with a version under an unversioned root",
        {"composer.json": {"name": "root"}, "code/A/composer.json": {"version": "1.0.0"}},
        1,
    ),
    (
        "every manifest untagged",
        {"composer.json": {"name": "root"}, "code/A/composer.json": {"name": "a"}},
        0,
    ),
    (
        # nebula-dev-tools#28. Under the old rule this was the failure Nebula-Admin#283 had to
        # resolve by stamping the estate's release number into the file strangers copy.
        "an example with no version, under a versioned root",
        {
            "composer.json": {"version": "1.0.0"},
            "dev/examples/Thing/composer.json": {"name": "example"},
        },
        0,
    ),
    (
        "an example declaring a version of its own",
        {
            "composer.json": {"version": "1.0.0"},
            "dev/examples/Thing/composer.json": {"version": "3.2.1"},
        },
        0,
    ),
    (
        # The exemption is the examples path, not `dev/`. Nothing in the estate ships a manifest
        # under `dev/fixtures` today, and if one arrives this case is where the decision gets
        # made rather than inherited.
        "a manifest under dev/ but not under dev/examples",
        {
            "composer.json": {"version": "1.0.0"},
            "dev/fixtures/Thing/composer.json": {"name": "fixture"},
        },
        1,
    ),
    (
        # Excluded before the exemption existed and for a different reason: a generator's golden
        # output is not a package. Held here so the two lists cannot be collapsed into one.
        "a generated manifest under Test/",
        {
            "composer.json": {"version": "1.0.0"},
            "code/A/Test/Unit/_files/golden/composer.json": {"name": "golden"},
        },
        0,
    ),
]

for name, manifests, expected in CASES:
    with tempfile.TemporaryDirectory() as tmp:
        problems: list[str] = []
        gate.check(build(Path(tmp) / "pkg", manifests), problems)
        expect(name, len(problems), expected)


# ---------------------------------------------------------------------------
# WHERE THE CHECKOUT LIVES MUST NOT CHANGE WHAT IT CHECKS (#31)
#
# The exclusions were substrings tested against the absolute path, so a repository that merely sat
# under a directory named `tests` had every manifest beneath it skipped, and the gate reported the
# root it adds back unconditionally and passed. Every case above ran from a temp directory whose
# name happens to contain none of those words, which is why none of them could see it.
# ---------------------------------------------------------------------------

DISAGREEING = {
    "composer.json": {"version": "1.0.0"},
    "code/A/composer.json": {"version": "0.9.0"},
}

for parent in ("tests", "Test", "vendor", "dev-tools", "node_modules", "harmless"):
    with tempfile.TemporaryDirectory() as tmp:
        problems = []
        tree = build(Path(tmp) / parent / "estate" / "pkg", DISAGREEING)
        read, _ = gate.check(tree, problems)
        expect(f"a tree under {parent}/ still reads both manifests", read, 2)
        expect(f"a tree under {parent}/ still reports the disagreement", len(problems), 1)


# The other direction, which a careless fix breaks: those names still exclude when they are
# BENEATH the tree. Matching segments rather than substrings makes position 0 reachable for the
# first time, and `vendor/` at the top of a repository is the commonest manifest in the estate.
with tempfile.TemporaryDirectory() as tmp:
    problems = []
    tree = build(
        Path(tmp) / "pkg",
        {
            "composer.json": {"version": "1.0.0"},
            "vendor/acme/lib/composer.json": {"version": "7.7.7"},
            "node_modules/thing/composer.json": {"version": "6.6.6"},
            "code/A/Test/Unit/_files/golden/composer.json": {"name": "golden"},
            "dev-tools/vendor/qoliber/nebula-dev-tools/composer.json": {"name": "the tools"},
        },
    )
    read, _ = gate.check(tree, problems)
    expect("somebody else's manifests beneath the tree are still excluded", read, 1)
    expect("and none of them is reported", problems, [])

# Segment equality, not a prefix: a directory whose name merely starts with an excluded one is a
# real directory belonging to the repository.
with tempfile.TemporaryDirectory() as tmp:
    problems = []
    tree = build(
        Path(tmp) / "pkg",
        {"composer.json": {"version": "1.0.0"}, "vendors/mine/composer.json": {"version": "0.9.0"}},
    )
    read, _ = gate.check(tree, problems)
    expect("a directory called vendors is not the vendor directory", read, 2)
    expect("so its disagreement is reported", len(problems), 1)

# The example exemption is two CONSECUTIVE segments, wherever they appear.
for layout, exempt in (("dev/examples/Thing", True), ("examples/dev/Thing", False),
                       ("code/dev/examples/Thing", True), ("dev/Thing", False)):
    with tempfile.TemporaryDirectory() as tmp:
        problems = []
        tree = build(
            Path(tmp) / "pkg",
            {"composer.json": {"version": "1.0.0"}, f"{layout}/composer.json": {"name": "no version"}},
        )
        gate.check(tree, problems)
        expect(f"{layout} is {'exempt' if exempt else 'held to the version'}",
               len(problems), 0 if exempt else 1)


# ---------------------------------------------------------------------------
# reported rather than silent, which is the basis the exemption was accepted on
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    root = build(
        Path(tmp) / "pkg",
        {
            "composer.json": {"version": "1.0.0"},
            "code/A/composer.json": {"version": "1.0.0"},
            "dev/examples/Thing/composer.json": {"name": "example"},
        },
    )
    printed = io.StringIO()
    with contextlib.redirect_stdout(printed):
        code = gate.main(root)
    said = printed.getvalue()

    expect("a tree with an exempt example passes", code, 0)
    expect(
        "the exempt manifest is named in the output",
        "dev/examples/Thing/composer.json" in said,
        True,
    )
    expect("the exemption says why", "an example is not a member" in said, True)
    expect("the exempt manifest is not counted as compared", "2 manifest(s)" in said, True)


if failures:
    print("version-policy selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print(f"version-policy selftest: {len(CASES) + 4 + 12 + 4 + 4} known-answer case(s) agree with the gate.")
sys.exit(0)
