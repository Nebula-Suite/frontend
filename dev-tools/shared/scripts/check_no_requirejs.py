#!/usr/bin/env python3
"""RequireJS may only appear where a file says why, and the list may only shrink.

WHY THIS EXISTS

Nebula's mission statement says no Knockout and no RequireJS. Knockout is genuinely at zero.
RequireJS was not: when this gate was written the base layout override stripped it admin wide and
four sales layouts deliberately put it back for core screens that had not been rebuilt yet.

That was a correct decision, made one screen at a time, with a comment in each layout naming the
screen it is for. What was missing is that nobody wrote down that the list should shrink, and
nothing failed when it grew. **An exception with no gate becomes a second default.** This is the
gate. The full list, with a reason per entry, is
`docs-repo:nebula-admin/modernization/requirejs-exceptions.md`.

It worked. All four of those layouts are converted, and as of 2026-08-22 the estate stands at
baseline 5 in Nebula-Admin (four core mechanisms it does not own, plus one bootstrap loaded only
when a merchant's carrier can print shipping labels) and baseline 0 in both nebula-storefront and
nebula-pro. The storefront was already there and had never been measured; Pro was one dead
`data-mage-init` away and nobody knew. Keep this docstring honest: it is the first thing anyone
reads when the gate goes red.

WHY IT HAS TO IGNORE COMMENTS

Roughly two thirds of the estate's `require([` hits are docblocks recording what a file replaced.
Measured in Nebula-Admin when this was written, a plain `git grep -c 'require(\['` reported fifteen
files where ten had a live call; in nebula-storefront today it reports fifteen files where NONE do.
Those comments are the project's memory: they are the reason a future reader does not reintroduce the
thing that was removed. A gate that counted them would pressure people to delete the record in
order to go green, which is the exact opposite of what this gate is for.

So every file is stripped of block comments (`/* */`), XML and HTML comments (`<!-- -->`) and
whole-line `//` comments before it is searched. Stripping preserves line numbers by replacing a
comment with the newlines it contained, so a finding still reports the line you can open.

WHAT IT LOOKS FOR

* `require([`            AMD call site.
* `requirejs/require.js` a layout bootstrapping RequireJS back onto a page.
* `define([` / `define(function` AMD module definition. Note the shape: bare `define(` is NOT
  matched, because in a `.phtml` that is PHP's own `define('CONST', 1)` and flagging it would be
  a false positive on ordinary PHP.
* `data-mage-init` / `x-magento-init` the markup handshake that makes core boot a widget.

EMIT IS NOT THE SAME AS READ

Two files match `data-mage-init` because they PARSE core's markup rather than produce it.
`ts/components/test-connection.ts` reads the JSON payload core's system config renders and binds a
native click handler instead of booting RequireJS to interpret it; `css/source/config/buttons.css`
styles that same core button by the attribute core already put there. That is the desired end
state, not debt. They are allowlisted with that reason, and the reason is there so a future reader
does not "clean them up" and reintroduce a RequireJS dependency to do what native code already does.

THE ALLOWLIST, AND WHY IT LOOKS LIKE THIS

`dev-tools/requirejs-allowlist.txt`, one `path :: reason` per line, beside the other baselines
this repository owns (`css-classes-baseline.txt`, `module-sequence-baseline.txt`). It lives in the
CONSUMER repo, not in this tools package, for the same reason those do: it describes this tree, and
a list you cannot edit from the repository it describes is a list nobody updates.

Three rules, each answering a way the previous non-gate failed:

1. An entry with no reason FAILS. An allowlist you can append to silently is the mechanism that
   produced this problem in the first place.
2. `# baseline: N` caps the number of entries. Adding a line without lowering N turns the gate
   red, so the list cannot grow by accident.
3. A stale entry FAILS: an allowlisted file with no live hit left means the debt is gone and the
   line must go with it. Together with rule 2, the list can only shrink.

Exit 1 and name every offender, with the file and line.
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from nebula_packages import is_read_only_mirror, mirror_skip_note, packages_in  # noqa: E402  (needs the scripts dir on the path first)

# The CONSUMER's root, for the same reason check_css_classes.py takes one: this script ships in
# qoliber/nebula-dev-tools and sits in a vendor directory whose depth the consumer decides, so
# `__file__` points into vendor and every path below would resolve to nothing.
ROOT = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path.cwd().resolve()
ALLOWLIST = ROOT / "dev-tools/requirejs-allowlist.txt"

# Where source lives in a Nebula package. `design` is the theme, `code` is the modules.
PACKAGE_SOURCE_DIRS = ("code", "design")

# `.php` is here because a Block or ViewModel can emit the handshake in a string just as easily as
# a template can, and until 2026-08-22 the gate could not see that. Adding it cost nothing: 2891 PHP
# files across the three repositories, zero live sites, and the two that match a plain grep are
# docblocks in nebula-storefront explaining what the base-layout reset strips. Comment stripping
# already covers those, and PHP's own `define('X', 1)` is not matched because the `define` pattern
# requires `define([` or `define(function`.
SUFFIXES = {".phtml", ".php", ".js", ".ts", ".xml", ".html", ".css"}

# Built output and generated maps are not source, and a `.md` that talks about RequireJS is
# documentation doing its job.
EXCLUDE_PARTS = ("vendor", "node_modules", "dist", "build", "generated")

BLOCK_COMMENT = re.compile(r"/\*.*?\*/", re.DOTALL)
XML_COMMENT = re.compile(r"<!--.*?-->", re.DOTALL)
LINE_COMMENT = re.compile(r"^[ \t]*(?://|\*).*$", re.MULTILINE)

PATTERNS: list[tuple[str, re.Pattern[str], set[str] | None]] = [
    ("require([", re.compile(r"require\(\s*\["), None),
    ("requirejs/require.js", re.compile(r"requirejs/require\.js"), None),
    ("define([", re.compile(r"\bdefine\(\s*(?:\[|function\b)"), {".js", ".ts", ".phtml"}),
    ("data-mage-init", re.compile(r"data-mage-init"), None),
    ("x-magento-init", re.compile(r"x-magento-init"), None),
]


def strip_comments(text: str) -> str:
    """Blank out comments while keeping every line number intact.

    Only WHOLE-LINE `//` comments are removed. A trailing `//` is left alone on purpose: stripping
    it needs a string-aware parser, and without one a URL (`https://example.test`) loses the rest
    of its line and the gate starts missing real hits inside string literals.
    """

    def blank(match: re.Match[str]) -> str:
        return "\n" * match.group(0).count("\n")

    text = BLOCK_COMMENT.sub(blank, text)
    text = XML_COMMENT.sub(blank, text)
    return LINE_COMMENT.sub("", text)


def scan_roots() -> list[str]:
    """The paths, relative to this repository, that hold its source.

    Three layouts, and the gate has to read all three or it silently answers about part of an
    estate while sounding like it answered about the estate:

    * `Nebula-Admin` is one package and keeps its source in `code/` and `design/`.
    * `nebula-pro` is a monorepo whose packages each keep source in `packages/<name>/code/`.
    * `nebula-storefront` is a monorepo whose packages ARE Magento modules and themes, laid out at
      the package root (`Block/`, `etc/`, `view/`, `Magento_Catalog/`), with no `code/` at all.

    So: every package this repository contributes, its `code` and `design` if it has either, and
    the package root itself if it has neither. `EXCLUDE_PARTS` keeps `vendor`, `node_modules` and
    build output out either way.
    """
    roots: list[str] = []
    for package in packages_in(ROOT):
        relative = package.relative_to(ROOT)
        prefix = "" if str(relative) == "." else f"{relative}/"

        found = [base for base in PACKAGE_SOURCE_DIRS if (package / base).is_dir()]
        if found:
            roots.extend(f"{prefix}{base}" for base in found)
        elif prefix:
            # A package laid out as a Magento module: the package root IS the source root. Never
            # the repository root, which would sweep its docs, site and tooling as if they shipped.
            roots.append(prefix.rstrip("/"))

    return roots


def source_files() -> list[Path]:
    """Tracked source under every root `scan_roots()` found.

    Tracked, because an untracked experiment in a working tree is not something CI can see and
    failing on it would make the gate depend on who is standing where.
    """
    roots = scan_roots()
    if not roots:
        return []

    try:
        listed = subprocess.run(
            ["git", "-C", str(ROOT), "ls-files", "--", *roots],
            capture_output=True,
            text=True,
            check=True,
        ).stdout.splitlines()
    except (subprocess.CalledProcessError, FileNotFoundError):
        listed = [
            str(p.relative_to(ROOT))
            for base in roots
            for p in (ROOT / base).rglob("*")
            if p.is_file()
        ]

    out = []
    for rel in listed:
        path = ROOT / rel
        if path.suffix not in SUFFIXES:
            continue
        if any(part in EXCLUDE_PARTS for part in path.parts):
            continue
        if not path.is_file():
            continue
        out.append(path)
    return sorted(out)


def findings() -> dict[str, list[tuple[int, str]]]:
    """rel path -> [(line number, what matched)], live code only."""
    found: dict[str, list[tuple[int, str]]] = {}
    for path in source_files():
        try:
            text = path.read_text(encoding="utf-8", errors="replace")
        except OSError:
            continue

        stripped = strip_comments(text)
        hits: list[tuple[int, str]] = []
        for lineno, line in enumerate(stripped.splitlines(), start=1):
            for label, pattern, suffixes in PATTERNS:
                if suffixes is not None and path.suffix not in suffixes:
                    continue
                if pattern.search(line):
                    hits.append((lineno, label))
        if hits:
            found[str(path.relative_to(ROOT))] = hits
    return found


def read_allowlist() -> tuple[dict[str, str], int | None, list[str]]:
    """Returns (path -> reason, declared baseline, entries with no reason)."""
    if not ALLOWLIST.exists():
        return {}, None, []

    entries: dict[str, str] = {}
    unreasoned: list[str] = []
    baseline: int | None = None

    for raw in ALLOWLIST.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line:
            continue
        if line.startswith("#"):
            match = re.match(r"#\s*baseline:\s*(\d+)", line)
            if match:
                baseline = int(match.group(1))
            continue
        path, sep, reason = line.partition("::")
        if not sep or not reason.strip():
            unreasoned.append(line)
            continue
        entries[path.strip()] = reason.strip()

    return entries, baseline, unreasoned


def main() -> int:
    if is_read_only_mirror(ROOT):
        print(mirror_skip_note(ROOT))
        return 0

    if not scan_roots():
        print("skip: no package source on disk here, so the question does not apply")
        return 0

    allowed, baseline, unreasoned = read_allowlist()
    live = findings()

    if not ALLOWLIST.exists():
        print(
            f"RequireJS check FAILED: {ALLOWLIST.relative_to(ROOT)} does not exist.\n"
            "Create it with a '# baseline: N' line and one 'path :: reason' per exception.",
            file=sys.stderr,
        )
        return 1

    if unreasoned:
        print(
            "RequireJS check FAILED: allowlist entries with no reason.\n"
            "Every line must be 'path :: why this one is allowed'. An allowlist you can append to\n"
            "silently is the mechanism that produced this problem.\n",
            file=sys.stderr,
        )
        for line in unreasoned:
            print(f"  {line}", file=sys.stderr)
        return 1

    if baseline is None:
        print(
            "RequireJS check FAILED: the allowlist has no '# baseline: N' line, so nothing caps\n"
            "its size and it can grow silently. Add one naming the current number of entries.",
            file=sys.stderr,
        )
        return 1

    if len(allowed) > baseline:
        print(
            f"RequireJS check FAILED: the allowlist has {len(allowed)} entries but declares a\n"
            f"baseline of {baseline}. The list may only shrink. If you are genuinely removing\n"
            "RequireJS, lower the baseline. If you are adding an exception, do not.",
            file=sys.stderr,
        )
        return 1

    unlisted = {path: hits for path, hits in live.items() if path not in allowed}
    stale = sorted(path for path in allowed if path not in live)

    if unlisted:
        print("RequireJS check FAILED: live RequireJS in files the allowlist does not name.\n", file=sys.stderr)
        for path in sorted(unlisted):
            print(f"  {path}", file=sys.stderr)
            for lineno, label in unlisted[path]:
                print(f"      line {lineno}: {label}", file=sys.stderr)
        print(
            "\nRemove it, or add 'path :: reason' to dev-tools/requirejs-allowlist.txt and raise\n"
            "the baseline in the same commit, with the reason a reviewer would accept.\n"
            "Context: docs-repo:nebula-admin/modernization/requirejs-exceptions.md",
            file=sys.stderr,
        )
        return 1

    if stale:
        print(
            "RequireJS check FAILED: allowlist entries with nothing left to allow.\n"
            "The debt is gone, so the line goes too. Delete these and lower the baseline:\n",
            file=sys.stderr,
        )
        for path in stale:
            print(f"  {path}", file=sys.stderr)
        return 1

    sites = sum(len(hits) for hits in live.values())
    print(
        f"RequireJS: {sites} live call sites in {len(live)} files, every one allowlisted with a "
        f"reason (baseline {baseline})."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
