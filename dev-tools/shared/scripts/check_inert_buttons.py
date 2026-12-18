#!/usr/bin/env python3
r"""Core buttons whose intent `widget/button.phtml` throws away.

WHY THIS EXISTS

Nebula overrides `Magento_Backend::widget/button.phtml` and deliberately does not render the
`onclick` attribute core put on the button. That is the right call: the handlers core writes are
Prototype-era globals (`setLocation`, `deleteConfirm`, `submitAndReloadArea`) and rendering them
would drag the mechanism this project removed back onto every admin page.

What the override does instead is RECOGNISE a small number of shapes and rebuild them natively: a
`setLocation('<url>')` becomes an `<a href>`, a `$('edit_form').submit()` and a `data-mage-init`
save event become a real `type="submit"`. Everything else it silently drops, and a button with no
handler and no attribute is indistinguishable, in the DOM and on the screen, from one that works.

That is not hypothetical. New Invoice, New Shipment, add-tracking, the Tax Rate save button and
Create Order's Submit Order all shipped this way: they rendered, the console was clean, the gate was
green, and the button did nothing. Every one was found by a person clicking it.

WHY IT HAS TO BE STATIC

A dropped `onclick` leaves NO trace in the rendered page. There is no attribute to assert on, no
console warning, no failed request — the browser sweep in
`tests/playwright/specs/admin-legacy-require-sweep.spec.ts` cannot see this class at all, by
construction. The only place the evidence still exists is core's PHP, where the button was asked
for. So this gate compares what core hands to a `Widget\Button` against what the template keeps.

An earlier attempt at a runtime detector reported zero and looked like good news. It was excluding
anything inside an Alpine component, and Nebula puts `x-data` on `<body>`.

WHAT COUNTS AS A BUTTON

An `onclick` counts when it reaches `Magento\Backend\Block\Widget\Button`, the block whose template
this is: `addButton()`, `buttonList->add()`, `buttonList->update($id, 'onclick', ...)`, an
`addChild`/`createBlock` naming the class, `setOnclick()` on it.

A `data-mage-init` button event counts WHEREVER it is declared, including in the ButtonProviders and
split-button options that never touch `addButton` and render through
`Magento_Ui::control/button/default.phtml` instead. That template is not overridden here and keeps
the attribute, so those buttons fail differently — the attribute is in the DOM, and nothing reads
it, because the RequireJS that used to is gone. Same outcome, different corpse.

Scoping them out would have been defensible and would also have been the mistake this plan is
about: three of the nine `saveAndContinueEdit` sites live there (product edit's split button,
customer's and search synonyms' dedicated `SaveAndContinueButton`), so a gate that only read
`addButton` would have reported six, looked complete, and hidden a third of the class.

What is NOT counted is `on_click` on a UI-control button. That one really does render, as an inline
listener through `SecureHtmlRenderer`. Whether the global it names still exists is the runtime
detector's question, in the browser sweep.

HOW THE CLASSIFIER WORKS

Core almost never writes a literal `onclick`. It writes a PHP concatenation:

    'onclick' => 'setLocation(\'' . $this->getUrl('catalog/*/') . '\')'

so a plain string comparison against the template's regexes answers about the PHP, not about the
HTML that reaches the browser. Every expression is therefore reduced to a SHAPE first: string
literals contribute their own text, and anything dynamic (a variable, a method call, a `{$x}`
interpolation) contributes a single placeholder standing for "some string". The shape above is
`setLocation('<>')`, which is exactly what the template's pattern is written against.

Local `$var = ...;` assignments are resolved one level, because core builds several handlers that
way (`$deleteOnClick`, `$confirmMessage`) and leaving them opaque would report a false drop.

THE BASELINE

`dev-tools/inert-buttons-baseline.txt`, same shape and same three rules as
`requirejs-allowlist.txt`: `path :: reason`, an entry with no reason fails, `# baseline: N` caps
the total, and a listed file with nothing left to drop fails as stale.

N counts SITES, not lines, so adding a tenth dropped button to a file already listed still turns
the gate red. Most of the baseline is on screens Nebula has fully replaced, where the core button is
correctly dead; the point is not that the number is zero, it is that the number is written down and
can only go down.

Exit 1 and name every offender, with the file, the line and the shape that was dropped.
"""

from __future__ import annotations

import json
import os
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import theme_dir  # noqa: E402  (needs the scripts dir on the path first)

ROOT = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path.cwd().resolve()
BASELINE = ROOT / "dev-tools/inert-buttons-baseline.txt"
# The theme moved to `design/adminhtml/Nebula/backend/` at the #339 merge (`37598234`,
# 2026-09-19 16:41). Until 2026-09-20
# this pointed at the old `Qoliber/Nebula/` path, so the file was never found and the run
# reported "this repository does not override widget/button.phtml" — a confident PASS built on
# a false statement, since the override is 234 lines and does exactly what this check is about
# (#54).
THEME = theme_dir(ROOT)
TEMPLATE = ROOT / THEME / "Magento_Backend/templates/widget/button.phtml"

# What a dynamic PHP sub-expression becomes in a shape: "some string, we cannot know which".
DYN = "<>"

# The calls that hand data to a Magento\Backend\Block\Widget\Button. `add` and `update` are
# generic names, so they only count when the receiver mentions a button list; the rest are
# unambiguous on their own.
BUTTON_CALLS = {"addButton", "addChild", "createBlock", "setOnclick", "setOnClick"}
RECEIVER_CALLS = {"add", "update", "setData"}

ONCLICK_KEY = re.compile(r"""['"]onclick['"]\s*=>\s*""", re.IGNORECASE)
ONCLICK_UPDATE = re.compile(r"""->\s*update\s*\(\s*[^,]+,\s*['"]onclick['"]\s*,\s*""", re.IGNORECASE)
ONCLICK_SETTER = re.compile(r"""->\s*setOnclick\s*\(\s*""", re.IGNORECASE)
MAGE_INIT_EVENT = re.compile(
    r"""['"]mage-init['"]\s*=>\s*\[\s*['"]button['"]\s*=>\s*\[\s*['"]event['"]\s*=>\s*['"](\w+)['"]""",
    re.IGNORECASE,
)
ASSIGNMENT = re.compile(r"^\s*(\$\w+)\s*=\s*", re.MULTILINE)


def strip_comments(text: str) -> str:
    """Blank out PHP comments, keeping every byte position, so a docblock is not a finding.

    This walks the file rather than running a `/\*.*?\*/` regex over it, because core writes URLs
    like `$this->getUrl('adminhtml/*/')` and a regex has no idea that the `/*` inside that string
    literal is not a comment. It opens one, finds the `*/` at the end of the NEXT docblock, and
    blanks out everything between — including the rest of the expression it was asked about.

    Measured while writing this: five buttons reported a truncated shape (`setLocation('<>` with no
    closing paren) and two more reported a bare placeholder, so seven working buttons looked dead.
    A detector that cannot read the file it is judging is worse than no detector, because its output
    is a list someone will act on.

    Characters are replaced one for one with spaces, so line and column numbers stay exact.
    """
    out = list(text)
    i, n = 0, len(text)
    while i < n:
        ch = text[i]
        if ch in "'\"":
            quote = ch
            i += 1
            while i < n:
                if text[i] == "\\":
                    i += 2
                    continue
                if text[i] == quote:
                    i += 1
                    break
                i += 1
            continue
        if ch == "/" and i + 1 < n and text[i + 1] == "*":
            end = text.find("*/", i + 2)
            end = n if end == -1 else end + 2
            for j in range(i, end):
                if out[j] != "\n":
                    out[j] = " "
            i = end
            continue
        if (ch == "/" and i + 1 < n and text[i + 1] == "/") or ch == "#":
            end = text.find("\n", i)
            end = n if end == -1 else end
            for j in range(i, end):
                out[j] = " "
            i = end
            continue
        i += 1
    return "".join(out)


def read_expression(text: str, start: int) -> str:
    """The PHP expression beginning at `start`, up to the `,` or bracket that ends it."""
    depth = 0
    quote = ""
    i = start
    while i < len(text):
        ch = text[i]
        if quote:
            if ch == "\\":
                i += 2
                continue
            if ch == quote:
                quote = ""
        elif ch in "'\"":
            quote = ch
        elif ch in "([{":
            depth += 1
        elif ch in ")]}":
            if depth == 0:
                break
            depth -= 1
        elif ch in ",;" and depth == 0:
            break
        i += 1
    return text[start:i].strip()


def split_concat(expr: str) -> list[str]:
    """Split a PHP expression on the `.` operators that are not inside a string or a call."""
    parts: list[str] = []
    depth = 0
    quote = ""
    current = []
    i = 0
    while i < len(expr):
        ch = expr[i]
        if quote:
            current.append(ch)
            if ch == "\\" and i + 1 < len(expr):
                current.append(expr[i + 1])
                i += 2
                continue
            if ch == quote:
                quote = ""
        elif ch in "'\"":
            quote = ch
            current.append(ch)
        elif ch in "([{":
            depth += 1
            current.append(ch)
        elif ch in ")]}":
            depth -= 1
            current.append(ch)
        elif ch == "." and depth == 0:
            # `1.5` is a float, not a concatenation. Only split when a side is not a digit.
            before = "".join(current).strip()
            if before and not before[-1].isdigit():
                parts.append(before)
                current = []
            else:
                current.append(ch)
        else:
            current.append(ch)
        i += 1
    tail = "".join(current).strip()
    if tail:
        parts.append(tail)
    return parts


INTERPOLATION = re.compile(r"\{\$[^}]*\}|\$\w+(?:->\w+|\[[^\]]*\])*")


def literal_value(part: str) -> str | None:
    """The runtime text of a PHP string literal, or None when the part is dynamic."""
    if len(part) < 2 or part[0] not in "'\"" or part[-1] != part[0]:
        return None
    quote, body = part[0], part[1:-1]
    if quote == "'":
        return body.replace("\\'", "'").replace("\\\\", "\\")
    body = body.replace('\\"', '"').replace("\\\\", "\\")
    return INTERPOLATION.sub(DYN, body)


def shape(expr: str, variables: dict[str, str], depth: int = 0) -> str:
    """The expression reduced to the string it renders, with `<>` for anything dynamic."""
    expr = expr.strip()
    if depth < 3 and expr in variables:
        return shape(variables[expr], variables, depth + 1)

    out = []
    for part in split_concat(expr):
        value = literal_value(part)
        if value is None and depth < 3 and part in variables:
            value = shape(variables[part], variables, depth + 1)
        out.append(DYN if value is None else value)
    return "".join(out)


def local_variables(text: str) -> dict[str, str]:
    """`$name` -> its assigned expression, for names assigned exactly once in the file.

    Once, because a name assigned in two branches has two shapes and guessing which one reaches
    the button would be inventing an answer. Those stay dynamic and are reported as such.
    """
    seen: dict[str, list[str]] = {}
    for match in ASSIGNMENT.finditer(text):
        seen.setdefault(match.group(1), []).append(read_expression(text, match.end()))
    return {name: values[0] for name, values in seen.items() if len(values) == 1}


# ---------------------------------------------------------------------------------------------
# What the template keeps. These mirror `widget/button.phtml`; when it learns a new shape, teach
# it here in the same commit or the gate reports a fix that already landed.
# ---------------------------------------------------------------------------------------------

KEPT = [
    ("submit", re.compile(r"\$\(\s*(['\"])(.+?)\1\s*\)\s*\.submit\(\s*\)")),
    ("link", re.compile(r"^\s*setLocation\(\s*(['\"])(.*?)\1\s*\)\s*;?\s*$")),
    # `Widget\Form\Container`'s Reset: the same call with an UNQUOTED argument, which is the one
    # character that kept it out of the pattern above and dead on every generic form container.
    ("link", re.compile(r"^\s*setLocation\(\s*window\.location\.href\s*\)\s*;?\s*$")),
]

# The `button.event` values the template converts to a submit. `saveAndContinueEdit` posts a
# `back=edit` field with it, so the two stay two different actions rather than one action twice.
KEPT_EVENTS = {"save", "saveAndContinueEdit"}


def classify(text: str) -> str | None:
    """What the template does with this onclick shape: a kind, or None when it drops it."""
    for kind, pattern in KEPT:
        if pattern.search(text):
            return kind
    return None


def enclosing_calls(text: str, position: int) -> list[tuple[str, str]]:
    """Every `name(` still open at `position`, innermost last, with the receiver before it."""
    stack: list[tuple[str, str]] = []
    quote = ""
    i = 0
    while i < position:
        ch = text[i]
        if quote:
            if ch == "\\":
                i += 2
                continue
            if ch == quote:
                quote = ""
        elif ch in "'\"":
            quote = ch
        elif ch in "([{":
            head = text[max(0, i - 120):i]
            name = re.search(r"(\w+)\s*$", head)
            stack.append((name.group(1) if name else "", head))
        elif ch in ")]}":
            if stack:
                stack.pop()
        i += 1
    return stack


def is_button_site(text: str, position: int) -> bool:
    """Whether the data at `position` is on its way to a Widget\\Button."""
    for name, head in enclosing_calls(text, position):
        if name in BUTTON_CALLS:
            return True
        if name in RECEIVER_CALLS and "button" in head.lower():
            return True
        if name in {"addChild", "createBlock"} and "Button" in head:
            return True
    return False


def block_files(vendor: Path) -> list[Path]:
    return sorted(
        path
        for package in sorted(vendor.glob("*/*"))
        if (package / "Block").is_dir()
        for path in (package / "Block").rglob("*.php")
    )


def findings(vendor: Path) -> list[dict]:
    found: list[dict] = []
    for path in block_files(vendor):
        try:
            raw = path.read_text(encoding="utf-8", errors="replace")
        except OSError:
            continue
        if "onclick" not in raw.lower() and "mage-init" not in raw:
            continue

        text = strip_comments(raw)
        variables = local_variables(text)
        line_of = lambda pos: text.count("\n", 0, pos) + 1  # noqa: E731

        # ONCLICK_KEY is a bare array key and needs its surroundings checked; the other two name
        # the call themselves and are their own evidence. Asking `is_button_site` about them was a
        # bug worth recording: it inspects the calls OPEN at that position, and `->update(` has not
        # opened yet at its own match start, so every `buttonList->update($id, 'onclick', ...)` in
        # core fell out of the scan silently — including Create Order's Submit Order. The detector
        # was under-reporting the exact class it exists to find, and the runtime sweep is what
        # noticed. Two detectors, because one of them is always wrong about something.
        for pattern, self_evident in ((ONCLICK_KEY, False), (ONCLICK_UPDATE, True), (ONCLICK_SETTER, True)):
            for match in pattern.finditer(text):
                if not self_evident and not is_button_site(text, match.start()):
                    continue
                expression = read_expression(text, match.end())

                # `buttonList->update($id, 'onclick', null)` REMOVES a handler. Core does that
                # when it is about to hand the same button a `data-mage-init` instead, so counting
                # it would report a button as dead on the strength of the line that cleans up
                # after the one that made it work.
                if expression.strip().lower() in {"null", "''", '""'}:
                    continue

                rendered = shape(expression, variables)
                found.append({
                    "path": path,
                    "line": line_of(match.start()),
                    "asked": "onclick",
                    "renderer": "nebula",
                    "shape": rendered,
                    "kept": classify(rendered),
                })

        for match in MAGE_INIT_EVENT.finditer(text):
            # No `is_button_site` filter here: `'mage-init' => ['button' => ['event' => ...]]` is
            # a button declaration wherever it appears, and three of core's most important ones
            # (product edit's split button, customer's and search synonyms' dedicated
            # `SaveAndContinueButton`) are ButtonProviders that never touch `addButton`.
            event = match.group(1)
            widget = is_button_site(text, match.start())
            found.append({
                "path": path,
                "line": line_of(match.start()),
                "asked": "mage-init",
                "renderer": "nebula" if widget else "core",
                "shape": f"button.event = {event}",
                "kept": "submit" if (widget and event in KEPT_EVENTS) else None,
            })
    return found


def host_magento() -> Path | None:
    """The Magento code tree whose core Blocks decide which buttons exist.

    `NEBULA_MAGENTO_ROOT` wins when set (`main()` refuses one without `vendor/magento`), the variable the
    PHPUnit bootstrap already honours: only `vendor/` is read, so a bare code tree answers as
    well as an install. Otherwise the first parent with `app/etc/env.php` and `vendor/`.
    """
    named = os.environ.get("NEBULA_MAGENTO_ROOT", "").strip()
    if named:
        return Path(named).resolve()

    here = ROOT
    while here != here.parent:
        here = here.parent
        if (here / "app/etc/env.php").is_file() and (here / "vendor").is_dir():
            return here
    return None


def read_baseline() -> tuple[dict[str, str], int | None, list[str]]:
    if not BASELINE.exists():
        return {}, None, []

    entries: dict[str, str] = {}
    unreasoned: list[str] = []
    baseline: int | None = None

    for raw in BASELINE.read_text(encoding="utf-8").splitlines():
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


def declares_theme_dir() -> bool:
    """Whether `dev-tools/layout.json` names a theme, so a missing template is a wrong path, not no override."""
    try:
        declared = json.loads((ROOT / "dev-tools" / "layout.json").read_text()).get("theme_dir")
    except (OSError, ValueError, AttributeError):
        return False
    return isinstance(declared, str) and bool(declared.strip("/"))


def main() -> int:
    if not TEMPLATE.exists() and declares_theme_dir():
        print(f"inert button check FAILED: dev-tools/layout.json declares theme_dir {THEME}, but "
              f"{TEMPLATE.relative_to(ROOT)} does not exist.\nFix theme_dir, or add the override.",
              file=sys.stderr)
        return 1

    if not TEMPLATE.exists():
        print("skip: this repository does not override widget/button.phtml, so nothing here "
              "decides what a core button keeps")
        return 0

    named = os.environ.get("NEBULA_MAGENTO_ROOT", "").strip()
    if named and not (Path(named) / "vendor/magento").is_dir():
        print(f"inert button check FAILED: NEBULA_MAGENTO_ROOT is set to {named}, which holds no\n"
              "vendor/magento. Point it at a Magento code tree, or unset it.", file=sys.stderr)
        return 1

    host = host_magento()
    if host is None:
        print("skip: no surrounding Magento install and no NEBULA_MAGENTO_ROOT, and core's Blocks "
              "are where the buttons are asked for")
        return 0

    if not BASELINE.exists():
        print(
            f"inert button check FAILED: {BASELINE.relative_to(ROOT)} does not exist.\n"
            "Create it with a '# baseline: N' line and one 'path :: reason' per file.",
            file=sys.stderr,
        )
        return 1

    allowed, baseline, unreasoned = read_baseline()

    if unreasoned:
        print("inert button check FAILED: baseline entries with no reason.\n"
              "Every line must be 'path :: why this button being dead is acceptable'.\n",
              file=sys.stderr)
        for line in unreasoned:
            print(f"  {line}", file=sys.stderr)
        return 1

    if baseline is None:
        print("inert button check FAILED: the baseline has no '# baseline: N' line, so nothing\n"
              "caps the number of dead buttons and it can grow silently.", file=sys.stderr)
        return 1

    vendor = host / "vendor"
    all_sites = findings(vendor)
    dropped = [f for f in all_sites if f["kept"] is None]
    kept = [f for f in all_sites if f["kept"] is not None]

    by_file: dict[str, list[dict]] = {}
    for f in dropped:
        by_file.setdefault(str(f["path"].relative_to(vendor)), []).append(f)

    unlisted = {path: hits for path, hits in by_file.items() if path not in allowed}
    stale = sorted(path for path in allowed if path not in by_file)

    if len(dropped) > baseline:
        print(
            f"inert button check FAILED: {len(dropped)} core buttons are dropped but the baseline\n"
            f"declares {baseline}. The list may only shrink. If a button became inert, fix it or\n"
            "teach widget/button.phtml its shape; do not raise the number.",
            file=sys.stderr,
        )
        for path in sorted(unlisted or by_file):
            for hit in by_file[path]:
                print(f"  {path}:{hit['line']}  {hit['shape']}", file=sys.stderr)
        return 1

    if unlisted:
        print("inert button check FAILED: core buttons dropped in files the baseline does not "
              "name.\n", file=sys.stderr)
        for path in sorted(unlisted):
            print(f"  {path}", file=sys.stderr)
            for hit in unlisted[path]:
                print(f"      line {hit['line']}: {hit['asked']}  {hit['shape']}", file=sys.stderr)
        print(
            f"\nEither teach {THEME}/Magento_Backend/templates/widget/"
            "button.phtml\nthe shape, or add 'path :: reason' to dev-tools/inert-buttons-baseline"
            ".txt with the reason\nthis button being dead is acceptable — usually that Nebula has "
            "replaced the screen.",
            file=sys.stderr,
        )
        return 1

    if stale:
        print("inert button check FAILED: baseline entries with nothing left to drop.\n"
              "The debt is gone, so the line goes too. Delete these and lower the baseline:\n",
              file=sys.stderr)
        for path in stale:
            print(f"  {path}", file=sys.stderr)
        return 1

    core_rendered = sum(1 for f in dropped if f["renderer"] == "core")
    print(
        f"inert buttons: {len(all_sites)} core button handler(s) declared, {len(kept)} survive, "
        f"{len(dropped)} are inert in {len(by_file)} file(s) ({core_rendered} of them rendered by "
        f"a core template with nobody reading the attribute), every one baselined with a reason "
        f"(baseline {baseline})."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
