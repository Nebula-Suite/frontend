#!/usr/bin/env python3
"""No new BEM class names, and the baseline may only shrink.

Owner decision 2026-11-07: no BEM anywhere. A BEM name is `block__element` or `block--modifier`.
Existing uses are frozen in `dev-tools/bem-baseline.txt` (one `path: class` line each), so the
sweep that removes them can happen at its own pace while nothing new gets added.

WHAT IT READS

Every tracked `.php`, `.phtml`, `.html`, `.ts`, `.js`, `.css`, `.scss` and `.less` file, minified and
built output skipped. A script whose first characters are the banner `/*! Bundles ` is a vendored
bundle (Tailwind's browser compiler, say) and is skipped too: minified code is not class names.

* Stylesheets: every `.selector` token in a rule prelude. Comments, strings, `url()` and
  declaration bodies are ignored, so custom properties (`--nebula-x`) and values never match.
* Templates: the value of every `class`, `:class`, `x-bind:class` and `className` attribute.
* Scripts: every string literal, split on whitespace, so `classList.add`, `querySelector('.a__b')`
  and class lists in objects are all seen. A token must be shaped like a class name from its
  first character (`a-z`), which keeps CLI flags (`--foo`) and Tailwind arbitrary values out.

* PHP: the string literals as in scripts (`'class' => 'nebula-control--color'`, class lists built
  in arrays), plus `class=` attributes written as inline HTML or in a heredoc.

A name ending in `__` or `--` is a dynamic prefix (`'nebula-chip--' . $tone`) and counts: the
suffix is a modifier that has to be written somewhere.

The key is `path: class`, not a line number, so unrelated edits do not churn the baseline. A
second use of an already baselined class in the same file is not caught; that is the price of a
stable key.

Exit 1 on any name not in the baseline, and on any baseline line that no longer matches, so the
file can only shrink. Prints `skip:` when the repository has no baseline file.
"""

from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path.cwd().resolve()
BASELINE = ROOT / "dev-tools" / "bem-baseline.txt"

CSS_EXT = {".css", ".scss", ".less"}
SCRIPT_EXT = {".ts", ".js", ".mjs"}
PHP_EXT = {".php"}
TEMPLATE_EXT = {".phtml", ".html"}
SKIPPED_PARTS = {"vendor", "node_modules", "dist", "build", "generated", "pub", ".git"}

BUNDLE_BANNER = "/*! Bundles "

BEM = r"[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:(?:__|--)[a-z0-9]+(?:-[a-z0-9]+)*)+(?:__|--)?|[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:__|--)"
BEM_TOKEN = re.compile(rf"^(?:{BEM})$")
SELECTOR_CLASS = re.compile(rf"\.((?:{BEM}))(?![\w-])")
# Name(s) allowed to contain separators in a class attribute: any word chars, `-` and `_`.
CLASS_ATTR = re.compile(
    r"""(?:class|className)\s*=\s*(?:"([^"]*)"|'([^']*)'|\{?`([^`]*)`)""", re.IGNORECASE
)
WORD = re.compile(r"[A-Za-z][\w-]*")
STRING_LITERAL = re.compile(r""""(?:\\.|[^"\\\n])*"|'(?:\\.|[^'\\\n])*'|`(?:\\.|[^`\\])*`""")
BLOCK_COMMENT = re.compile(r"/\*.*?\*/", re.S)
HTML_COMMENT = re.compile(r"<!--.*?-->", re.S)
LINE_COMMENT = re.compile(r"^\s*//.*$", re.M)


def tracked_files() -> list[Path]:
    """Tracked files of the right kind, from git so ignored build output never counts."""
    out = subprocess.run(
        ["git", "-C", str(ROOT), "ls-files", "-z"], capture_output=True, text=True, check=True
    ).stdout
    wanted = CSS_EXT | SCRIPT_EXT | TEMPLATE_EXT | PHP_EXT
    files = []
    for rel in filter(None, out.split("\0")):
        path = Path(rel)
        if path.suffix not in wanted or ".min." in path.name or path.name.endswith(".d.ts"):
            continue
        if set(path.parts) & SKIPPED_PARTS:
            continue
        files.append(path)
    return sorted(files)


def blank(match: re.Match[str]) -> str:
    """Replace a comment by the newlines it held, so nothing else shifts."""
    return "\n" * match.group(0).count("\n")


def css_names(text: str) -> set[str]:
    """Classes named in rule preludes, the text before each `{`. Declarations end at `;` or `}`, so values never reach the selector pattern."""
    text = BLOCK_COMMENT.sub(blank, text)
    text = re.sub(r"url\([^)]*\)", "url()", text)
    text = STRING_LITERAL.sub('""', text)
    names: set[str] = set()
    prelude = ""
    for char in text:
        if char == "{":
            names.update(SELECTOR_CLASS.findall(prelude))
            prelude = ""
        elif char in ";}":
            prelude = ""
        else:
            prelude += char
    return names


def template_names(text: str) -> set[str]:
    text = HTML_COMMENT.sub(blank, BLOCK_COMMENT.sub(blank, text))
    names: set[str] = set()
    for match in CLASS_ATTR.finditer(text):
        value = next(group for group in match.groups() if group is not None)
        names.update(token for token in WORD.findall(value) if BEM_TOKEN.match(token))
    return names


def script_names(text: str) -> set[str]:
    text = LINE_COMMENT.sub("", BLOCK_COMMENT.sub(blank, text))
    names: set[str] = set()
    for literal in STRING_LITERAL.findall(text):
        for token in re.split(r"[\s,;:()\[\]{}<>=\"'`]+", literal[1:-1]):
            token = token.lstrip(".")
            if BEM_TOKEN.match(token):
                names.add(token)
    return names


def found() -> set[str]:
    """Every `path: class` this repository uses today."""
    result: set[str] = set()
    for path in tracked_files():
        text = (ROOT / path).read_text(encoding="utf-8", errors="replace")
        if path.suffix in SCRIPT_EXT and text.startswith(BUNDLE_BANNER):
            continue
        if path.suffix in CSS_EXT:
            names = css_names(text)
        elif path.suffix in SCRIPT_EXT:
            names = script_names(text)
        elif path.suffix in PHP_EXT:
            names = script_names(text) | template_names(text)
        else:
            names = template_names(text)
            for block in re.findall(r"<style\b[^>]*>(.*?)</style>", text, re.S | re.I):
                names |= css_names(block)
            for block in re.findall(r"<script\b[^>]*>(.*?)</script>", text, re.S | re.I):
                names |= script_names(block)
        result.update(f"{path}: {name}" for name in names)
    return result


def baseline() -> set[str]:
    return {
        line.strip()
        for line in BASELINE.read_text(encoding="utf-8").splitlines()
        if line.strip() and not line.startswith("#")
    }


def main() -> int:
    if not BASELINE.exists():
        print("skip: no dev-tools/bem-baseline.txt, this repository has not adopted the gate")
        return 0

    current = found()
    known = baseline()
    new = sorted(current - known)
    stale = sorted(known - current)

    if new:
        print("BEM check FAILED: no new `block__element` or `block--modifier` class names.\n", file=sys.stderr)
        print("\n".join(f"  {line}" for line in new), file=sys.stderr)
        print(
            "\nOwner decision 2026-11-07: no BEM anywhere. Use a flat, descriptive class name.",
            file=sys.stderr,
        )
        return 1

    if stale:
        print(
            "BEM baseline is stale: these are listed but no longer used.\n"
            "Delete them from dev-tools/bem-baseline.txt:\n  " + "\n  ".join(stale),
            file=sys.stderr,
        )
        return 1

    print(f"BEM: no new BEM class names ({len(known)} baselined in {len(tracked_files())} files read).")
    return 0


if __name__ == "__main__":
    sys.exit(main())
