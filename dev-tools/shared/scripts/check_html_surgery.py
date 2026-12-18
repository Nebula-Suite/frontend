#!/usr/bin/env python3
"""Assert that no `after`/`around` plugin anchors a pattern to the end of the HTML it edits.

WHY THIS EXISTS. A plugin that splices markup into another block's rendered output is
editing a string it does not own and did not finish. Interception is a chain: every
plugin at a lower sortOrder has already appended to that output, and nothing tells you
who they are. Anchoring on `$` asserts that your plugin is the last one to touch it.

Siteation_AdminNebulaThemeSwitcher made that assertion. It placed the admin theme
switcher with `/<\\/ul>\\s*<\\/nav>\\s*$/` against the menu block's HTML, and
Mirasvit_Core plugs the same `toHtml()` at the default sortOrder of 0 and appends a
`<script>`. The anchor was mid-string from the day that module was installed.

What made it silent is the second half, and it is worth knowing on its own:

    $updated = preg_replace($pattern, $insert, $result, 1);
    return is_string($updated) ? $updated : ($result . $insert);   // never runs

`preg_replace` does not report a miss. It returns the SUBJECT, unchanged, which is a
string — so the fallback written for exactly this case could not fire and the markup
was dropped without a trace. In a legacy admin theme the dropped markup was the only
control that leads back to Nebula, so switching away from Nebula became one-way and
the way back was editing `core_config_data` by hand. Nothing logged, nothing threw,
and the page looked entirely normal.

WHAT TO DO INSTEAD. Find the anchor by position (`strpos`, `strrpos`) and splice with
`substr`. Position is indifferent to anything appended past it, and it cannot silently
reinterpret `$1` or a backslash in the markup being inserted the way a replacement
string can. Then make the miss visible: emit the fragment somewhere rather than
discarding it, or say so out loud. Placement is cosmetic; presence usually is not.

SCOPE. Files under a `Plugin/` directory, in methods named `after*` or `around*`, and
only for patterns that match MARKUP — the body has to contain a `<`. That last part is
the difference between the two end-anchored patterns this estate has: the switcher's
`<\/ul>\s*<\/nav>\s*$` over HTML somebody else finished, and ArrayFieldRenderPlugin's
`#\[value\](\[\])?$#` over a field name it just read from an element, which is
correct and always will be. Anchoring is only a defect when the subject is a document
the method does not own the end of. If a markup case here is genuinely the last word on
its subject, say so on the line or the line above:

    // nebula-gates: end-anchor ok — this string is built three lines up

WHAT IT DOES NOT SEE. The enclosing method is the nearest `function` above the call, so
a private helper that an after-plugin delegates to is read as itself and is not asked
about. On the switcher both patterns were the same mistake and only the one in
`afterToHtml()` would have been reported here — enough to send a reader to the file,
which is what a gate is for, and less than the file deserves.

Usage:  python3 scripts/check_html_surgery.py [package-root]
Exit:   0 clean, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from nebula_templates import line_of  # noqa: E402

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

SKIP_DIRS = frozenset({'.git', 'node_modules', 'vendor', 'Test', 'tests', 'dist'})

PREG_CALL = re.compile(
    r'\bpreg_(?:replace|replace_callback|match|match_all|split)\s*\(\s*'
)
FUNCTION = re.compile(r'\bfunction\s+(\w+)\s*\(')
INTERCEPTS = ('after', 'around')
OPT_OUT = 'nebula-gates: end-anchor ok'

# Bracket-style delimiters are legal in PCRE and rare in this estate, but a pattern that
# opens with one closes with its mate rather than a repeat of itself.
CLOSERS = {'(': ')', '{': '}', '[': ']', '<': '>'}


def php_files(root: Path) -> list[Path]:
    return [
        p for p in sorted(root.rglob('*.php'))
        # `/Plugin/` is an INCLUSION and stays a path substring; see nebula_paths' header.
        if '/Plugin/' in str(p) and not is_inside(p, root, SKIP_DIRS)
    ]


def read_literal(text: str, start: int) -> str | None:
    """The PHP string literal starting at `start`, or None when the argument is not one.

    A pattern held in a constant or built at runtime is not readable here and is not
    guessed at.
    """
    if start >= len(text) or text[start] not in '\'"':
        return None

    quote = text[start]
    i = start + 1
    while i < len(text):
        if text[i] == '\\':
            i += 2
            continue
        if text[i] == quote:
            return text[start + 1:i]
        i += 1
    return None


def pattern_body(literal: str) -> str | None:
    """What is between the delimiters, or None when the literal is not a delimited pattern."""
    if not literal:
        return None

    delimiter = literal[0]
    closer = CLOSERS.get(delimiter, delimiter)
    end = literal.rfind(closer)

    return literal[1:end] if end > 0 else None


def is_end_anchored_markup(body: str) -> bool:
    """True when the pattern matches markup and can only match at the end of the subject.

    `\\$` is a literal dollar and `$` inside a character class is a literal too, so both
    are counted out — an anchor is a bare `$` last, allowing for the `\\s*` that usually
    precedes it and for the `D`/`m` reader who put whitespace in the pattern.
    """
    if '<' not in body:
        return False

    trimmed = body.rstrip()
    if not trimmed.endswith('$'):
        return False

    before = trimmed[:-1]
    backslashes = len(before) - len(before.rstrip('\\'))
    return backslashes % 2 == 0


def enclosing_method(text: str, offset: int) -> str | None:
    name = None
    for match in FUNCTION.finditer(text, 0, offset):
        name = match.group(1)
    return name


def excused(text: str, offset: int) -> bool:
    """The opt-out, on the offending line or the one above it."""
    line_start = text.rfind('\n', 0, offset) + 1
    previous_start = text.rfind('\n', 0, line_start - 1) + 1
    line_end = text.find('\n', offset)
    window = text[previous_start:line_end if line_end != -1 else len(text)]

    return OPT_OUT in window


def main(root: Path) -> int:
    files = php_files(root)
    problems: list[str] = []
    intercepting_methods = 0

    for path in files:
        text = path.read_text(errors='replace')
        seen: set[str] = set()

        for match in FUNCTION.finditer(text):
            if match.group(1).startswith(INTERCEPTS):
                seen.add(match.group(1))
        intercepting_methods += len(seen)

        for call in PREG_CALL.finditer(text):
            method = enclosing_method(text, call.start())
            if method is None or not method.startswith(INTERCEPTS):
                continue

            literal = read_literal(text, call.end())
            if literal is None:
                continue

            body = pattern_body(literal)
            if body is None or not is_end_anchored_markup(body) or excused(text, call.start()):
                continue

            problems.append(
                f'  {path.relative_to(root)}:{line_of(text, call.start())}: '
                f'{method}() anchors {literal} to the end of its subject.\n'
                f'      Interception is a chain: a plugin at a lower sortOrder has already\n'
                f'      appended to that output, so the anchor is mid-string and the pattern\n'
                f'      matches nothing. preg_replace answers a miss with the SUBJECT, which is\n'
                f'      a string, so an is_string() fallback cannot see it either.\n'
                f'      Locate the anchor with strpos/strrpos and splice with substr.'
            )

    if problems:
        print('html surgery FAILED:\n', file=sys.stderr)
        print('\n\n'.join(problems), file=sys.stderr)
        return 1

    if not intercepting_methods:
        # "No plugins" and "wrong root" are different answers.
        print(f'html surgery: {len(files)} plugin file(s), no after/around method to check.')
        return 0

    print(f'html surgery: {intercepting_methods} after/around method(s) across '
          f'{len(files)} plugin file(s), none anchors to the end of its subject.')
    return 0


if __name__ == '__main__':
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else '.').resolve()))
