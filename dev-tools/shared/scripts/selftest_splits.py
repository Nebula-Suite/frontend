#!/usr/bin/env python3
"""The splits gate fails on trees whose defects are known, in both directions and every layout.

WHY THIS EXISTS

The reverse direction of `check_splits` (everything on disk is in the map) existed for weeks
while matching nothing in nebula-pro, because its discovery knew only the `code/<V>/<M>` layout.
The gate reported "10 prefixes, all present" over a map listing ten of eleven packages: a pass,
about a question nobody asked (#42). A direction that has never been observed to fire is inert,
so every case here is a tree built with its defect known before the check runs, and the reverse
direction is exercised in each layout the estate ships: in-tree modules, adminhtml themes, and
monorepo packages, which is the layout the inert version could not see.

Usage:  python3 scripts/selftest_splits.py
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

import check_splits  # noqa: E402

failures: list[str] = []


def module(root: Path, prefix: str, name: str | None) -> None:
    """A registerable unit at `prefix`, with a composer.json unless `name` is None."""
    directory = root / prefix
    directory.mkdir(parents=True)
    (directory / "registration.php").write_text("<?php\n")
    if name is not None:
        (directory / "composer.json").write_text(json.dumps({"name": name}))


def package(root: Path, prefix: str, name: str) -> None:
    """A monorepo package at `prefix` (no registration.php: composer.json is the marker)."""
    directory = root / prefix
    directory.mkdir(parents=True)
    (directory / "composer.json").write_text(json.dumps({"name": name}))


def mapped(root: Path, splits: list[tuple[str, str]], not_split: dict[str, str] | None = None) -> None:
    (root / "dev-tools").mkdir(parents=True, exist_ok=True)
    (root / "dev-tools" / "splits.json").write_text(json.dumps({
        "splits": [{"prefix": p, "package": n, "repo": "Example/mirror"} for p, n in splits],
        "not_split": not_split or {},
    }))


def run(root: Path) -> tuple[int, str, str]:
    out, err = io.StringIO(), io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
        code = check_splits.main(root.resolve())
    return code, out.getvalue(), err.getvalue()


def case(name: str) -> Path:
    root = Path(tempfile.mkdtemp(prefix=f"splits-{name}-"))
    return root


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def expect_says(name: str, said: str, phrase: str) -> None:
    if phrase not in said:
        failures.append(f"  {name}: expected the output to say {phrase!r}. It said:\n{said}")


# A consistent tree in every layout at once passes, and the pass names what it compared.
root = case("consistent")
module(root, "code/Acme/One", "acme/module-one")
module(root, "design/adminhtml/Acme/backend", "acme/theme-backend")
package(root, "packages/module-two", "acme/module-two")
module(root, "code/Acme/Fixture", "acme/fixture")
mapped(root, [
    ("code/Acme/One", "acme/module-one"),
    ("design/adminhtml/Acme/backend", "acme/theme-backend"),
    ("packages/module-two", "acme/module-two"),
], {"code/Acme/Fixture": "generator output, must never ship"})
code, out, err = run(root)
expect("consistent tree passes", code, 0)
expect_says("pass names the mapped prefixes", out, "packages/module-two -> acme/module-two")
expect_says("pass names the exceptions", out, "code/Acme/Fixture: deliberately not split")
if "3 prefixes" in out:
    failures.append("  pass output leads with a count again; it must name the entries instead")

# Direction one: a mapped prefix absent from disk.
root = case("prefix-missing")
module(root, "code/Acme/One", "acme/module-one")
mapped(root, [("code/Acme/One", "acme/module-one"), ("code/Acme/Gone", "acme/module-gone")])
code, out, err = run(root)
expect("missing prefix fails", code, 1)
expect_says("missing prefix is named", err, "code/Acme/Gone does not exist")

# Direction two: a mapped prefix with no manifest.
root = case("no-manifest")
module(root, "code/Acme/One", None)
mapped(root, [("code/Acme/One", "acme/module-one")])
code, out, err = run(root)
expect("missing composer.json fails", code, 1)
expect_says("missing composer.json is named", err, "no composer.json")

# Direction three: map and manifest disagree on the name.
root = case("name-mismatch")
module(root, "code/Acme/One", "acme/module-other")
mapped(root, [("code/Acme/One", "acme/module-one")])
code, out, err = run(root)
expect("name mismatch fails", code, 1)
expect_says("both names appear", err, "declares 'acme/module-other'")

# Direction four, in-tree module layout: a module on disk the map has never heard of.
root = case("forgotten-module")
module(root, "code/Acme/One", "acme/module-one")
module(root, "code/Acme/Forgotten", "acme/module-forgotten")
mapped(root, [("code/Acme/One", "acme/module-one")])
code, out, err = run(root)
expect("forgotten in-tree module fails", code, 1)
expect_says("the forgotten module is named", err, "code/Acme/Forgotten")

# Direction four, theme layout: a theme on disk the map has never heard of.
root = case("forgotten-theme")
module(root, "code/Acme/One", "acme/module-one")
module(root, "design/adminhtml/Acme/backend", "acme/theme-backend")
mapped(root, [("code/Acme/One", "acme/module-one")])
code, out, err = run(root)
expect("forgotten theme fails", code, 1)
expect_says("the forgotten theme is named", err, "design/adminhtml/Acme/backend")

# Direction four, monorepo layout: THE regression. Ten-of-eleven read as complete because
# discovery matched nothing under packages/. A map deliberately one short must fail.
root = case("forgotten-package")
for i in range(1, 4):
    package(root, f"packages/module-{i}", f"acme/module-{i}")
mapped(root, [(f"packages/module-{i}", f"acme/module-{i}") for i in range(1, 3)])
code, out, err = run(root)
expect("incomplete monorepo map fails", code, 1)
expect_says("the unmapped package is named", err, "packages/module-3")

# Direction five: a non-empty map over a tree discovery cannot see is a loud failure, not a
# silently inert reverse direction.
root = case("blind-discovery")
(root / "lib" / "thing").mkdir(parents=True)
(root / "lib" / "thing" / "composer.json").write_text(json.dumps({"name": "acme/thing"}))
mapped(root, [("lib/thing", "acme/thing")])
code, out, err = run(root)
expect("blind discovery fails", code, 1)
expect_says("blindness is stated, not silent", err, "discovery found no split candidates")

# Bookkeeping: not_split naming a directory that is gone, and a prefix in both lists.
root = case("stale-exception")
module(root, "code/Acme/One", "acme/module-one")
mapped(root, [("code/Acme/One", "acme/module-one")], {"code/Acme/Gone": "was a fixture"})
code, out, err = run(root)
expect("stale not_split fails", code, 1)
expect_says("the stale entry is named", err, "code/Acme/Gone")

root = case("both-lists")
module(root, "code/Acme/One", "acme/module-one")
mapped(root, [("code/Acme/One", "acme/module-one")], {"code/Acme/One": "also excepted"})
code, out, err = run(root)
expect("splits-and-not_split overlap fails", code, 1)
expect_says("the overlap is named", err, "splits AND not_split")

# A consumer without a split map publishes no mirrors: the gate skips instead of failing.
root = case("no-map")
module(root, "code/Acme/One", "acme/module-one")
code, out, err = run(root)
expect("an absent split map skips with rc 0", code, 0)
expect_says("and says so", out, "skip: no splits.json, skipped")

if failures:
    print("selftest_splits FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print(f"selftest_splits: the gate answers as documented on 11 known trees.")
sys.exit(0)
