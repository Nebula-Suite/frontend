#!/usr/bin/env python3
"""Shared template-reading helpers for the structural checks.

Extracted from check_form_labels.py on 2026-08-13, when the accessibility detectors needed the
same three things. Both of the functions below exist because of a bug that was found the hard way,
and both are worth reading before writing a fourth scanner that skips them.
"""

from __future__ import annotations

import re

# The alternation matters: a template that opens PHP and never closes it (every one that is pure
# PHP does) has no `?>` to match, and without the second branch the whole file is read as raw HTML.
# `field/select.phtml` reported a `<select>` that only exists inside a comment.
PHP_BLOCK = re.compile(r'<\?(?:php|=)(?:.*?\?>|.*\Z)', re.DOTALL)

# The inside of an opening tag, up to but not including its `>`. A quoted attribute value is
# consumed whole, so a `>` inside one (Alpine's `n > 1`, `() => x`) does not end the tag and hide
# every attribute after it (nebula-dev-tools#57).
TAG_BODY = r'''(?:[^>"']|"[^"]*"|'[^']*')*'''


def without_php(text: str) -> str:
    """The same text with every PHP block blanked out, character for character.

    A tag is matched as `<input[^>]*>`, and an inline `<?= ... ?>` inside an attribute contains a
    `>` that ends the match early. A tree row builds its handlers from `<?= $i ?>.uid`, so half the
    tag was invisible and an attribute added after it was never seen. Blanking rather than deleting
    keeps every offset, so reported line numbers still point at the real line.
    """
    return PHP_BLOCK.sub(
        # Newlines are kept, spaces everywhere else. Blanking them too would collapse a multi-line
        # PHP block onto one line and every reported line number below it would be wrong.
        lambda m: ''.join('\n' if ch == '\n' else ' ' for ch in m.group(0)),
        text,
    )


def attribute(name: str, tag: str) -> str | None:
    """The value of `name` or `:name` on this tag, or None. Alpine's `:id` is an id too."""
    match = re.search(r'\s:?' + name + r'\s*=\s*(["\'])(.*?)\1', tag, re.IGNORECASE | re.DOTALL)

    return match.group(2).strip() if match else None


def has_attribute(name: str, tag: str) -> bool:
    """True when the tag carries `name` or Alpine's bound `:name`."""
    return re.search(r'\s:?' + name + r'\s*=', tag, re.IGNORECASE) is not None


def line_of(text: str, offset: int) -> int:
    return text.count('\n', 0, offset) + 1


def summarise(tag: str, width: int = 90) -> str:
    """A tag collapsed onto one line, for a report that has to stay readable."""
    return ' '.join(tag.split())[:width]


def event_handler(event: str, tag: str) -> str | None:
    """The body of an Alpine handler for `event`, or None.

    Separate from `attribute()` on purpose, and the reason is a bug this cost. `attribute()`
    matches `\s:?name=`, which requires whitespace before the name — correct for `id`, `:id` and
    every ordinary attribute. Alpine's shorthand is `@click`, where the character before the name
    is `@`, so `attribute('click', tag)` never matched a single handler in the estate. The
    announcement detector using it reported a confident zero across 300-odd templates, which read
    exactly like a clean result.

    Modifiers (`@click.stop`, `@click.prevent.self`) are part of the attribute name and are matched
    here, because a handler that stops propagation is still a handler.
    """
    match = re.search(
        r'(?:@|x-on:)' + re.escape(event) + r'(?:\.\w+)*\s*=\s*(["\'])(.*?)\1',
        tag,
        re.IGNORECASE | re.DOTALL,
    )

    return match.group(2).strip() if match else None
