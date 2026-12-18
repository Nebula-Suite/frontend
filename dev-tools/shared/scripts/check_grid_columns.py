#!/usr/bin/env python3
"""Skins set the grid tokens, not fixed column counts.

Owner decision 2026-12-11 (nebula-frontend#254): a skin may change `--grid-card-min`, the gap and
`--grid-max-cols`, so the core grid primitive keeps deciding how many columns fit. A hard-coded
`grid-template-columns: repeat(3, ...)` in a skin overrides that and breaks at narrow widths.

WHAT IT FLAGS

`grid-template-columns` declarations whose value contains `repeat(<integer>,` in a tracked `.css`,
`.scss`, `.less` file or a `<style>` block of a `.html`/`.phtml` file. `repeat(auto-fill, ...)`,
`repeat(auto-fit, ...)` and `repeat(var(...), ...)` are fine. Comments are ignored.

OPT IN AND THE SWITCH

A repository adopts the gate by committing `dev-tools/grid-columns-gate` holding one word:
`warn` (GitHub warning annotations, exit 0) or `error` (same lines, exit 1). Switching to error
is changing that word. Prints `skip:` when the file is absent.
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path.cwd().resolve()
MODE_FILE = ROOT / "dev-tools" / "grid-columns-gate"

CSS_EXT = {".css", ".scss", ".less"}
HTML_EXT = {".html", ".phtml"}
SKIPPED_PARTS = {"vendor", "node_modules", "dist", "build", "generated", "pub", ".git"}

BLOCK_COMMENT = re.compile(r"/\*.*?\*/", re.S)
DECLARATION = re.compile(r"grid-template-columns\s*:\s*([^;}]*)", re.I)
FIXED_REPEAT = re.compile(r"repeat\(\s*\d+\s*,", re.I)


def tracked_files() -> list[Path]:
    """Tracked stylesheets and templates, from git so ignored build output never counts."""
    out = subprocess.run(
        ["git", "-C", str(ROOT), "ls-files", "-z"], capture_output=True, text=True, check=True
    ).stdout
    files = []
    for rel in filter(None, out.split("\0")):
        path = Path(rel)
        if path.suffix not in CSS_EXT | HTML_EXT or ".min." in path.name:
            continue
        if set(path.parts) & SKIPPED_PARTS:
            continue
        files.append(path)
    return sorted(files)


def blank(match: re.Match[str]) -> str:
    """Replace a comment by the newlines it held, so line numbers hold."""
    return "\n" * match.group(0).count("\n")


def hits(text: str) -> list[tuple[int, str]]:
    """Line and value of every fixed-count `grid-template-columns` in a stylesheet text."""
    text = BLOCK_COMMENT.sub(blank, text)
    return [
        (text.count("\n", 0, m.start()) + 1, " ".join(m.group(1).split()))
        for m in DECLARATION.finditer(text)
        if FIXED_REPEAT.search(m.group(1))
    ]


def found() -> list[tuple[Path, int, str]]:
    result = []
    for path in tracked_files():
        text = (ROOT / path).read_text(encoding="utf-8", errors="replace")
        if path.suffix in HTML_EXT:
            for block in re.finditer(r"<style\b[^>]*>(.*?)</style>", text, re.S | re.I):
                offset = text.count("\n", 0, block.start(1))
                result += [(path, offset + line, value) for line, value in hits(block.group(1))]
        else:
            result += [(path, line, value) for line, value in hits(text)]
    return result


def main() -> int:
    if not MODE_FILE.exists():
        print("skip: no dev-tools/grid-columns-gate, this repository has not adopted the gate")
        return 0
    mode = MODE_FILE.read_text(encoding="utf-8").strip()
    if mode not in ("warn", "error"):
        print(f"dev-tools/grid-columns-gate must hold `warn` or `error`, got {mode!r}", file=sys.stderr)
        return 1

    current = found()
    level = "error" if mode == "error" else "warning"
    for path, line, value in current:
        print(
            f"::{level} file={path},line={line}::fixed column count `{value}`. Set --grid-card-min "
            "and --grid-max-cols instead (nebula-frontend#254)."
        )
    if current and mode == "error":
        return 1
    print(f"grid-columns ({mode}): {len(current)} fixed column count(s) in {len(tracked_files())} files read.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
