#!/usr/bin/env python3
"""Assert that every admin template opens and closes the same number of <div>s.

A missing `</div>` in a template produces no error anywhere. PHP is happy, the
browser is happy, nothing is logged — the browser simply nests everything that
follows inside the element that was never closed. What the admin sees is a page
that renders "totally broken": on the category page a stray `</div>` removed in
a refactor put the entire edit form inside the 1/4-width tree sidebar, with the
action bar overlapping the heading. Three days on main, found by a person
looking at it.

That is the whole argument for this check. Every other gate in this repo can see
its failure; this class is invisible to all of them, and cheap to catch.

Counting is deliberately naive — `<div` versus `</div>` on the raw text — with
PHP blocks and HTML comments stripped first, because both routinely *mention*
tags they do not emit. Naive counting cannot understand a `<div>` emitted inside
one branch of a conditional and closed in another; in practice this codebase does
not do that, and if it starts, the file belongs in PAIRED below with a note
rather than having the check weakened for everyone.

Usage:  python3 scripts/check_template_balance.py [package-root]
Exit:   0 balanced, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

# Files that are intentionally unbalanced because they are one half of a pair:
# a shell that opens wrappers and a closer that shuts them, with the page's own
# content included between the two. Value is the expected delta.
PAIRED = {
    "form-shell.phtml": +1,
    "form-shell-close.phtml": -1,
}

PHP_BLOCK = re.compile(r"<\?php.*?\?>|<\?=.*?\?>", re.S)
HTML_COMMENT = re.compile(r"<!--.*?-->", re.S)
OPEN = re.compile(r"<div\b")
CLOSE = re.compile(r"</div>")


def delta(text: str) -> int:
    stripped = HTML_COMMENT.sub("", PHP_BLOCK.sub("", text))
    return len(OPEN.findall(stripped)) - len(CLOSE.findall(stripped))


def main(root: Path) -> int:
    # BOTH layouts. Nebula-Admin and the Pro packages put a module under `code/<Vendor>/<Module>/`;
    # nebula-storefront's packages ARE Magento modules, with `view/` directly at the package root and
    # no `code/` anywhere. The second glob is what makes this check answerable there at all: with
    # only the first, every one of its seven packages returned no templates and this script printed
    # "wrong root?" — a confident error about a correct invocation (nebula-frontend#237).
    templates = sorted(
        [
            *root.glob("code/*/*/view/adminhtml/templates/**/*.phtml"),
            *root.glob("view/adminhtml/templates/**/*.phtml"),
        ]
    )
    if not templates:
        # "No templates" and "wrong root" are different answers, and this said the second about
        # both until 2026-08-18, when the check began running per package: three Pro packages ship
        # no adminhtml markup at all — a translation engine behind a controller, an observer, and a
        # strategy pool — and each was reported as a misconfigured run.
        #
        # A package that ships module code and no adminhtml templates has been looked at and has
        # nothing to balance. A root that ships no module code at all is the mistake the original
        # message was written for. Tested as "does this ship a module" rather than "is there a
        # `code/` directory", because the second is one layout's spelling of the first.
        if (root / "code").is_dir() or (root / "etc/module.xml").is_file():
            print("skip: this package ships no adminhtml templates, so there is nothing to balance.")
            return 0

        print("error: no templates found — wrong root?", file=sys.stderr)
        return 1

    problems = []
    for path in templates:
        d = delta(path.read_text())
        expected = PAIRED.get(path.name, 0)

        if d == expected:
            continue

        rel = path.relative_to(root)
        if path.name in PAIRED:
            problems.append(
                f"  {rel}: delta {d:+d}, expected {expected:+d} as one half of a "
                f"documented pair. Either the pairing changed or a tag was lost."
            )
        elif d > 0:
            problems.append(
                f"  {rel}: {d} unclosed <div>. Everything rendered after this "
                f"template will be nested inside it."
            )
        else:
            problems.append(
                f"  {rel}: {-d} surplus </div>. These close an ancestor early, so "
                f"content after them escapes the container it was written into."
            )

    if problems:
        print("template <div> balance FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        return 1

    print(f"template <div> balance: {len(templates)} templates, all balanced.")
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
