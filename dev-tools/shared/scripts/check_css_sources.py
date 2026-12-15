#!/usr/bin/env python3
"""Every `@source` and relative `@import` in a stylesheet resolves from the file that declares it.

WHY THIS EXISTS

Tailwind does not warn about a `@source` that matches no files. It simply has less to scan, so
every utility used only behind that glob stops being emitted and the storefront renders slightly
wrong — no error, nothing logged, invisible to phpcs, phpstan, phpunit and the Vite build, which
exits 0. It is the worst failure shape in this estate, and `check_app_css_baseline.py` was written
for one instance of it in the admin theme (the seven-level climb that the metapackage conversion
breaks). This is the general form: rather than snapshotting the build output and comparing, ask the
cheaper and more direct question — does the path the stylesheet names actually exist.

WHAT MAKES THIS HARD TO GET RIGHT ONCE

A `@source` path is resolved relative to the stylesheet containing it, and a Magento package sits
at a different depth below the project root in each of the three layouts it legitimately lives in:

    vendor/<vendor>/<package>/                          a published install
    app/design/frontend/<Vendor>/<theme>/                a theme dropped into app/
    <monorepo>/packages/<package>/                       a path-repository dev checkout

So one committed relative path cannot be correct in all three, and a generator that computes it
with `realpath()` at generation time bakes in whichever layout it happened to run in. That is why
this gate reports rather than repairs: WHICH layout a repository should commit is a decision, and
the gate's job is to stop the answer drifting silently once it is made.

THE BASELINE

`dev-tools/css-sources-baseline.txt` records the directives that are known dead and accepted, one
per line as `<stylesheet-relative-to-root>\t<directive-path>`, with `#` comments. A dead directive
in the baseline is reported and does not fail; a dead directive NOT in the baseline fails. A
baseline entry that has started resolving fails too, because a stale allowance is how a baseline
stops being evidence — delete the line instead.

WHAT IT DOES NOT CHECK

Whether the glob matches any FILES. Only that the literal directory prefix before the first glob
metacharacter exists. A directory that exists and holds no `.phtml` is a live glob with nothing to
say today and something to say tomorrow; a directory that does not exist is a path that will never
resolve. Only the second is a defect, and conflating them would fail every module that ships
components but no templates.

Bare package specifiers (`@import "tailwindcss"`) are resolved by the bundler from node_modules,
not from the filesystem relative to the file, so they are skipped.

Usage:  python3 scripts/check_css_sources.py [package-root]
Exit:   0 when every directive resolves or is baselined, 1 otherwise.
"""

from __future__ import annotations

import os
import re
import sys
from pathlib import Path

# @source "..." / @import "..." — single or double quoted, optional url() around the import.
DIRECTIVE = re.compile(r"""@(source|import)\s+(?:url\()?\s*["']([^"']+)["']""")

# The literal part of a glob is everything before the first metacharacter.
GLOB_META = re.compile(r"[*?\[{]")

SKIP_DIRS = {"node_modules", "vendor", "dist", ".git", "test-results", "generated-fixtures"}

BASELINE_REL = "dev-tools/css-sources-baseline.txt"


def stylesheets(root: Path) -> list[Path]:
    """Every stylesheet in the package that is ours to check."""
    found = []
    for path in root.rglob("*.css"):
        if any(part in SKIP_DIRS for part in path.relative_to(root).parts):
            continue
        found.append(path)
    return sorted(found)


def directives(sheet: Path) -> list[tuple[str, str]]:
    """(kind, path) for every @source/@import in the sheet that names a filesystem path."""
    try:
        text = sheet.read_text(encoding="utf-8")
    except (OSError, UnicodeDecodeError):
        return []

    out = []
    for kind, target in DIRECTIVE.findall(text):
        # A bare specifier is a node_modules package, not a path on disk.
        if not (target.startswith(".") or target.startswith("/")):
            continue
        out.append((kind, target))
    return out


def resolves(sheet: Path, target: str) -> tuple[bool, Path]:
    """Does the directive's literal directory prefix exist? Returns (ok, the path tried)."""
    stem = GLOB_META.split(target, 1)[0]
    # A stem ending in / is already a directory; otherwise drop the (possibly partial) filename.
    candidate = stem if stem.endswith("/") else str(Path(stem).parent)
    resolved = Path(candidate) if candidate.startswith("/") else (sheet.parent / candidate)
    # normpath rather than resolve(): a dead path has nothing to resolve against, and resolve()
    # on a non-existent path is allowed to differ per platform.
    absolute = Path(os.path.normpath(str(resolved)))
    # An exact file target (no glob at all) is checked as a file.
    if not GLOB_META.search(target):
        exact = Path(os.path.normpath(str(sheet.parent / target)))
        return exact.exists(), exact
    return absolute.is_dir(), absolute


def load_baseline(root: Path) -> tuple[set[tuple[str, str]], bool]:
    path = root / BASELINE_REL
    if not path.exists():
        return set(), False

    accepted = set()
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.split("#", 1)[0].strip()
        if not line:
            continue
        sheet, _, target = line.partition("\t")
        accepted.add((sheet.strip(), target.strip()))
    return accepted, True


def main(argv: list[str]) -> int:
    root = Path(argv[0] if argv else ".").resolve()
    accepted, _ = load_baseline(root)

    dead: list[tuple[str, str, Path]] = []
    baselined: list[tuple[str, str]] = []
    checked = 0

    for sheet in stylesheets(root):
        rel = str(sheet.relative_to(root))
        for _, target in directives(sheet):
            checked += 1
            ok, tried = resolves(sheet, target)
            if ok:
                continue
            if (rel, target) in accepted:
                baselined.append((rel, target))
            else:
                dead.append((rel, target, tried))

    # A baseline entry that now resolves is an allowance nobody needs; leaving it in means the next
    # person reads the file as a description of the defect and gets a stale one.
    live = sorted(accepted - set(baselined))

    for rel, target, tried in dead:
        print(f"DEAD  {rel}")
        print(f"      {target}")
        print(f"      -> {tried}")
    for rel, target in live:
        print(f"STALE baseline entry now resolves — delete it: {rel}\t{target}")

    if baselined:
        print(f"{len(baselined)} known-dead directive(s) accepted by {BASELINE_REL}")

    # The count goes last: the gate runner echoes a passing check's final line, and that line
    # should say how much was asked. A stylesheet-free package passing 0 checks is not a pass,
    # and printing "0 directive(s) checked" is the only thing that makes it read as one.
    print(
        f"{checked} directive(s) checked, {len(dead)} dead, "
        f"{len(baselined)} baselined, {len(live)} stale baseline entries"
    )

    return 1 if (dead or live) else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
