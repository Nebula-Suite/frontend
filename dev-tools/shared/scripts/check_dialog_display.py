#!/usr/bin/env python3
"""Assert that no <dialog> in the estate sets its own `display`.

WHY THIS EXISTS. A closed <dialog> is hidden by one user-agent rule:

    dialog:not([open]) { display: none }

That is a UA declaration, so *any* author rule outranks it. Put `class="flex"` on
the element and the dialog is laid out while closed. It is invisible — .nebula-modal
fades a closed dialog to `opacity: 0` — but an `opacity: 0` element is still
hit-testable, so it silently eats every click that lands inside its box.

The email record picker did exactly this. Its dialog carried
`flex flex-col overflow-hidden`, so while closed it was a 512x251 box at (1193,36),
sitting directly over its own trigger at (1392,253). `document.elementFromPoint()`
at the button's centre returned the dialog's empty-state <p>. The button was
unclickable and nothing anywhere said so: no console error, no failing gate, no
layout that looked wrong. It read as "the picker is broken" and cost a session.

Nothing else can see this class of bug. The markup is well-formed, the class is
defined, the utility is emitted, the a11y detectors pass, the console is clean.
Only the cascade is wrong, and only at runtime.

WHAT IS ALLOWED. The panel look and the flex column belong on a <div> inside the
dialog — which is where the estate's other panels already put them (rule_editor,
searchable_multiselect, selection/search-modal). The dialog element itself takes
sizing (max-w-*), the .nebula-modal vocabulary, and nothing that touches display.

Sizing note, for the next person who reaches for `max-h-*` on a dialog:
.nebula-modal--sheet sets its own `max-height` in the components layer, which loads
after Tailwind's utilities, so a `max-h-*` utility on the element is ignored anyway.
Cap the inner column instead. That is not what this check enforces, but it is the
same lesson and this is where it will be read.

Usage:  python3 scripts/check_dialog_display.py [package-root]
Exit:   0 clean, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from nebula_templates import line_of, summarise, without_php  # noqa: E402

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

SKIP_DIRS = frozenset({'.git', 'node_modules', 'vendor', 'Test', 'tests', 'dist'})

# Every Tailwind utility that sets `display`, plus `hidden` — which is the same mistake
# pointing the other way: on an OPEN dialog it wins over the UA's `display: block` and
# the dialog opens to nothing at all.
DISPLAY_UTILITIES = {
    'block', 'inline-block', 'inline', 'flex', 'inline-flex', 'grid', 'inline-grid',
    'table', 'inline-table', 'table-caption', 'table-cell', 'table-column',
    'table-column-group', 'table-footer-group', 'table-header-group', 'table-row',
    'table-row-group', 'flow-root', 'contents', 'list-item', 'hidden',
}

# `open:flex` compiles to `dialog[open] { display: flex }` — it applies only while the
# dialog is open, which is exactly how you give an open dialog a display without
# resurrecting a closed one. The first draft of this check stripped every variant and
# flagged it, on the reasoning that "a variant prefix does not make it safe". That is true
# of a width or state variant — `md:flex` still lays a closed dialog out at that width,
# `hover:flex` still does when the pointer passes over the box — and false of this one,
# which is gated on the very attribute that decides the question. nebula-menu-manager's
# mobile menu uses it correctly and was the finding that caught the mistake.
SAFE_VARIANTS = {'open', '[open]'}

DIALOG_TAG = re.compile(r'<dialog\b[^>]*>', re.IGNORECASE | re.DOTALL)
CLASS_ATTR = re.compile(r'\s:?class\s*=\s*(["\'])(.*?)\1', re.IGNORECASE | re.DOTALL)
INLINE_DISPLAY = re.compile(r'\sstyle\s*=\s*(["\'])[^"\']*\bdisplay\s*:', re.IGNORECASE)


def offending_classes(tag: str) -> list[str]:
    """Display utilities on this tag, bare or behind a variant (`md:flex`, `open:grid`)."""
    found = []
    for match in CLASS_ATTR.finditer(tag):
        for token in match.group(2).split():
            parts = token.split(':')
            bare = parts[-1]
            if bare not in DISPLAY_UTILITIES:
                continue
            # Variants compose with AND, so ONE `open` anywhere in the chain is enough:
            # `open:md:flex` and `md:open:flex` are both `dialog[open]` inside a media query
            # and neither can match a closed dialog. Requiring every variant to be safe —
            # which this did first — rejected both of those correct forms.
            if any(v in SAFE_VARIANTS for v in parts[:-1]):
                continue
            found.append(token)
    return found


def templates_of(root: Path) -> list[Path]:
    return [
        p for p in sorted(root.rglob('*.phtml'))
        if not is_inside(p, root, SKIP_DIRS)
    ]


def main(root: Path) -> int:
    templates = templates_of(root)
    problems: list[str] = []
    dialogs = 0

    for path in templates:
        raw = path.read_text(errors='replace')
        # Blank PHP so an inline `<?= ... ?>` carrying a `>` cannot end the tag match early,
        # and so a docblock that merely *talks* about `class="flex"` is not read as markup.
        text = without_php(raw)
        for match in DIALOG_TAG.finditer(text):
            dialogs += 1
            tag = match.group(0)
            rel = path.relative_to(root)
            line = line_of(text, match.start())

            bad = offending_classes(tag)
            if bad:
                problems.append(
                    f'  {rel}:{line}: <dialog> sets display via {" ".join(bad)}.\n'
                    f'      While closed it lays out at full size, invisible at opacity 0 and\n'
                    f'      still hit-testable, so it swallows clicks on whatever it covers.\n'
                    f'      Move the display to a <div> inside the dialog.\n'
                    f'      {summarise(tag)}'
                )
            if INLINE_DISPLAY.search(tag):
                problems.append(
                    f'  {rel}:{line}: <dialog> sets display in a style attribute. Same problem,\n'
                    f'      and harder to see than a class.\n'
                    f'      {summarise(tag)}'
                )

    if problems:
        print('dialog display FAILED:\n', file=sys.stderr)
        print('\n\n'.join(problems), file=sys.stderr)
        return 1

    if not dialogs:
        # "No dialogs" and "wrong root" are different answers. A package that ships markup and
        # opens no overlay has been looked at and has nothing to check.
        print(f'dialog display: {len(templates)} template(s), no <dialog> to check.')
        return 0

    print(f'dialog display: {dialogs} <dialog>(s) across {len(templates)} template(s), '
          f'none sets its own display.')
    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
