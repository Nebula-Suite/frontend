#!/usr/bin/env python3
"""Every `nebula-*` class a template uses must be defined somewhere in the CSS.

This gate exists because of a real defect, not a hypothetical one. The category
merchandiser shipped `<table class="nebula-table">`, plus `nebula-heading`,
`nebula-muted`, `nebula-label` and `nebula-select` — five class names that are
not defined anywhere. The pages rendered unstyled, with table columns colliding,
and every one of the other sixteen gates passed. It was found by a person
opening the page, which is the most expensive way to find it.

An invented class name is invisible to phpcs (it is a string), to phpstan (it is
a string), to `nebula:lint` (it is not a definition) and to the template balance
check (the markup is well formed). Nothing but rendering the page could catch it
before this.

Scope, and why it is drawn here:

* Only `nebula-`-prefixed classes. Tailwind utilities are generated on demand
  and cannot be checked against a source file.
* Definitions are collected from `css/source/**` AND from the per-page
  `ts/styles/*.css` bundles, because a page bundle is a legitimate home for a
  component only that page uses.
* A repository whose packages ARE the modules (nebula-storefront, `packages/*/etc/module.xml`, no
  admin theme) is read on its own: every template and stylesheet under `packages/`, built output
  skipped, and no sibling swept. The roots below are the admin layout and would find nothing there.
* Dynamic class fragments are excluded: a name built by string concatenation in
  PHP or Alpine (`'nebula-chip--' . $tone`) has no literal to check, and
  demanding one would push people to write worse code to satisfy a gate.

There is a baseline. 51 classes were already undefined when this gate was
written, spread across NebulaTheme, NebulaStore and NebulaReports, and fixing
them is its own piece of work rather than a prerequisite for adding the check.
`dev-tools/css-classes-baseline.txt` holds those names; the gate fails on anything not in
it, so the existing debt is frozen and no new debt can be added. Same bargain as
`phpstan-baseline.neon`.

When a baselined class is finally defined or removed, the gate says so and asks
for the line to be deleted, so the baseline can only shrink.

Exit 1 and name every offender, with the file it appears in.
"""

from __future__ import annotations

import re
import sys
from collections.abc import Iterator
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import is_module_monorepo, own_files  # noqa: E402

# The CONSUMER's root. Until 2026-08-13 this script lived in the admin repo and `__file__` was a
# reliable way to find it; it now ships in nebula/dev-tools and sits in a vendor directory
# whose depth the consumer decides, so `__file__` points into vendor and every path below would
# resolve to nothing. It is invoked from the consumer root, and takes an explicit root for the
# cases where it is not.
ROOT = Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else Path.cwd().resolve()
# The admin theme's own stylesheets. DECLARED rather than discovered, so a wrong path here is not
# an empty glob — it is a directory that silently contributes nothing. Both entries pointed at
# `design/adminhtml/Qoliber/Nebula/…` until 2026-09-20, which has not existed since the namespace
# merge (`37598234`, 2026-09-19 16:41): the theme is `design/adminhtml/Nebula/backend/`, 63 CSS
# files, and not one of them was read. `.nebula-acl-panel` was reported used-but-undefined while
# defined in that tree (#54). The window was short — the move and this fix are the same day — but
# the mechanism is not: a declared path that stops existing produces no error at all.
DECLARED_CSS_SOURCES = [
    ROOT / "design/adminhtml/Nebula/backend/web/css/source",
    ROOT / "design/adminhtml/Nebula/backend/web/ts/styles",
]
CSS_SOURCES = list(DECLARED_CSS_SOURCES)
# A module in THIS repository that ships storefront markup also ships the stylesheet for it, at
# view/frontend/web/css. Until 2026-08-14 that directory was never read while the templates beside
# it WERE scanned, so every class defined there was reported as undefined — and 21 of them had been
# frozen into the baseline as debt they never were. The passkey module alone accounted for most of
# it: `nebula-passkey-login-frontend`, its BEM elements, the two-step and account panels.
#
# This is the same asymmetry the Pro-package comment below resolves in the other direction, and the
# reasoning is identical: a class is only "undefined" if the CSS that would define it was actually
# looked at. Read both sides, or scan neither.
CSS_SOURCES += sorted(ROOT.glob("code/*/*/view/frontend/web/css"))
# And the ADMIN side of exactly the same thing, added 2026-08-23. A module in this repository may
# ship an admin stylesheet at view/adminhtml/web/css and compile it there rather than into the
# theme bundle — Qoliber_NebulaEmailTemplateEditor does, so its block builder styles load
# module-scoped and work under any admin theme. Its templates were scanned and its stylesheet was
# not, so `.nebula-eb` was reported undefined while it was defined in the file next door.
#
# Third time this asymmetry has been found, in three different directories. The rule the frontend
# comment above states is the general one: read both sides, or scan neither.
CSS_SOURCES += sorted(ROOT.glob("code/*/*/view/adminhtml/web/css"))
TEMPLATE_ROOTS = [ROOT / "code"]

# Sibling Pro packages, which ship BOTH templates and their own stylesheet.
#
# They were outside this check until 2026-08-12, and the omission cost a feature. Nebula Image
# renders a focal-point overlay into the free media page and had no rule for any of its classes:
# the overlay is absolutely positioned, so it collapsed to 0x0, and the click handler divided by
# its width to get a fraction. Every focal point saved as NaN. Nothing failed, nothing logged, and
# the button even relabelled itself as though it had worked.
#
# Scanning their templates without their CSS would report every Pro class as undefined, so both
# sides are added together. `../Nebula-Admin` is excluded because this repo is already covered by
# the entries above, and the glob matches nothing when no Pro package is checked out beside it,
# which is the case in CI.
#
# ADMINHTML ONLY. A Pro package's `view/frontend` templates are storefront markup styled by the
# storefront theme, which this gate knows nothing about and should not: pointing it at
# NebulaCmsFrontend reports forty perfectly good slider and product-card classes as undefined. The
# subject here is the admin, so the scan is the admin area of each package.
#
# TWO GLOBS SINCE 2026-08-18, because a sibling can now be a monorepo. The nine Pro packages moved
# from `<sibling>/code/...` to `nebula-pro/packages/<name>/code/...`, and the single glob stopped
# matching them — which did not fail, it went quiet: with the templates out of view, seven classes
# the baseline records as missing became "no longer used", and the gate reported its own baseline
# as stale. A shrinking scan that reports the shrinkage as progress is the worst shape a gate can
# take, so the second glob is not a convenience.
PRO_ADMIN = sorted(
    p for p in list(ROOT.parent.glob("*/code/*/*/view/adminhtml"))
    + list(ROOT.parent.glob("*/packages/*/code/*/*/view/adminhtml"))
    if p.parts[len(ROOT.parent.parts)] != ROOT.name
)
CSS_SOURCES += [p / "web" / "css" for p in PRO_ADMIN]
TEMPLATE_ROOTS += [p / "templates" for p in PRO_ADMIN]
# A repository whose packages are the modules has none of the roots above. It answers about itself.
OWN_PACKAGES = is_module_monorepo(ROOT)
if OWN_PACKAGES:
    DECLARED_CSS_SOURCES = []
    CSS_SOURCES = []
    TEMPLATE_ROOTS = []
# The baseline is the CONSUMER's debt, not the tool's, so it lives with the consumer's other gate
# data in dev-tools/ rather than travelling with the shared script.
BASELINE = ROOT / "dev-tools" / "css-classes-baseline.txt"

# `class="..."` and Alpine's `:class="..."` / `x-bind:class`, plus PHP strings
# that clearly hold a class list.
CLASS_ATTR = re.compile(r"""class\s*=\s*["']([^"']*)["']""", re.IGNORECASE)
# The lookbehind matters: Tailwind colour utilities are named for the brand
# (`text-nebula-500`, `bg-nebula-100`), and a plain \b match happily reads
# "nebula-500" out of the middle of one and reports a class nobody wrote.
#
# BEM `__element` is matched whole, on BOTH sides, and the separator group is `[-_]+` for that
# reason. It used to be `[-_]`, a single character, so neither pattern could cross a `__` — and
# the two then disagreed about where to stop, because only NEBULA_CLASS ends in `\b`. That `\b`
# fails on the `_` and forces a backtrack to the previous hyphen, while CSS_DEFINED has no `\b`
# and simply stops. `nebula-media-tile__frame` was therefore read as `nebula-media` when used and
# `nebula-media-tile` when defined, so any block with three or more hyphen segments plus an element
# reported as undefined however carefully its rule was written.
#
# It went unnoticed while this gate only saw `Nebula-Admin/code`, because `nebula-media`,
# `nebula-form` and friends all happen to be defined in their own right and absorbed the truncated
# names. Pointing the gate at the Pro packages surfaced eight of them at once, all false, which is
# what made fixing it worth the baseline churn.
NEBULA_CLASS = re.compile(r"(?<![-\w])nebula-[a-z0-9]+(?:[-_]+[a-z0-9]+)*\b")
CSS_DEFINED = re.compile(r"\.(nebula-[a-z0-9]+(?:[-_]+[a-z0-9]+)*)")

# Classes assembled at runtime, so no literal can be verified. Each entry is the
# literal *prefix* that appears in the source.
DYNAMIC_PREFIXES = (
    "nebula-chip--",
    "nebula-toast--",
)


# A template may carry its own <style> block, and three classes in
# Qoliber_NebulaEmailTemplateEditor's editor.phtml are defined that way and nowhere else:
# `nebula-email-canvas`, `nebula-email-body`, `nebula-email-visual-hint`. They style an email
# preview whose look must NOT leak into the admin, which is a good reason to keep the rules beside
# the markup rather than in the theme bundle.
#
# Reading them is the same fix as the two directory globs above and follows from the same rule.
# It also means this gate no longer punishes a legitimate scoping decision.
INLINE_STYLE = re.compile(r"<style\b[^>]*>(.*?)</style>", re.S | re.I)


def template_files() -> Iterator[Path]:
    """Every `.phtml` this run reads, in the repository's own packages or under TEMPLATE_ROOTS."""
    if OWN_PACKAGES:
        yield from own_files(ROOT, "*.phtml")
        return
    for root in TEMPLATE_ROOTS:
        if root.exists():
            yield from root.rglob("*.phtml")


def stylesheet_files() -> Iterator[Path]:
    """Every `.css` this run reads: the repository's own packages, or the declared roots."""
    if OWN_PACKAGES:
        yield from own_files(ROOT, "*.css")
        return
    for root in CSS_SOURCES:
        if root.exists():
            yield from root.rglob("*.css")


def defined_classes() -> tuple[set[str], list[str], int]:
    """Every `nebula-*` class defined in the CSS this repository can see.

    Returns the classes, the DECLARED roots that were not there, and how many CSS files were read.
    The caller prints both, because a root that silently contributes nothing is exactly how this
    check came to report a defined class as undefined: `Path.exists()` is false, the loop skips,
    and the answer looks the same as one computed from a directory that was genuinely empty.

    Globbed roots are not reported. They legitimately match nothing in a repository that ships no
    module stylesheets, so listing them would be noise rather than a signal.
    """
    found: set[str] = set()
    missing_declared: list[str] = []
    files_read = 0

    for root in DECLARED_CSS_SOURCES:
        if not root.exists():
            missing_declared.append(str(root.relative_to(ROOT)))

    for path in stylesheet_files():
        files_read += 1
        found.update(CSS_DEFINED.findall(path.read_text(encoding="utf-8")))

    for path in template_files():
        for block in INLINE_STYLE.findall(path.read_text(encoding="utf-8")):
            found.update(CSS_DEFINED.findall(block))

    return found, missing_declared, files_read


def used_classes() -> dict[str, set[str]]:
    """class name -> set of files using it."""
    used: dict[str, set[str]] = {}
    for path in template_files():
        text = path.read_text(encoding="utf-8")
        for attr in CLASS_ATTR.findall(text):
            for name in NEBULA_CLASS.findall(attr):
                try:
                    label = str(path.relative_to(ROOT))
                except ValueError:
                    # A sibling Pro package, which is not under ROOT.
                    label = str(path.relative_to(ROOT.parent))
                used.setdefault(name, set()).add(label)
    return used


def baseline() -> set[str]:
    if not BASELINE.exists():
        return set()

    return {
        line.strip()
        for line in BASELINE.read_text(encoding="utf-8").splitlines()
        if line.strip() and not line.startswith("#")
    }


def main() -> int:
    defined, missing_declared, files_read = defined_classes()

    # Say what could not be read, every run, before any verdict. The old guard here fired only when
    # NOTHING anywhere was defined, which the module globs always prevent — so it could not fire in
    # the one failure mode it was written for, and the theme's 63 stylesheets went unread in silence
    # from the #339 merge onwards (#54). A declared root that is absent is reported whether or not
    # the run passes.
    if missing_declared:
        print(
            "declared CSS source(s) not present, so nothing they define is known here:\n"
            + "\n".join(f"  {path}" for path in missing_declared),
            file=sys.stderr,
        )

    if not files_read:
        print(
            "No CSS file was read from any source root. Every class will read as undefined, so "
            "this check cannot answer. Fix the roots rather than trusting the verdict.",
            file=sys.stderr,
        )
        return 1

    known = baseline()
    missing: dict[str, set[str]] = {}
    still_missing: set[str] = set()

    for name, files in used_classes().items():
        if name in defined:
            continue
        if any(name.startswith(prefix) for prefix in DYNAMIC_PREFIXES):
            continue
        if name in known:
            still_missing.add(name)
            continue
        missing[name] = files

    stale = sorted(known - still_missing)
    if stale:
        print(
            "CSS class baseline is stale: these are listed as missing but are now fine.\n"
            "Delete them from dev-tools/css-classes-baseline.txt:\n  "
            + "\n  ".join(stale),
            file=sys.stderr,
        )
        return 1

    if missing:
        print("CSS class check FAILED: these classes are used but defined nowhere.\n", file=sys.stderr)
        for name in sorted(missing):
            print(f"  .{name}", file=sys.stderr)
            for file in sorted(missing[name]):
                print(f"      {file}", file=sys.stderr)
        print(
            "\nDefine them in css/source/ (or the page's ts/styles bundle), or use an "
            "existing class.\nList what exists: "
            "grep -rho '\\.nebula-[a-z0-9_-]*' design/adminhtml/Nebula/backend/web/css/source/ | sort -u",
            file=sys.stderr,
        )
        return 1

    templates = sum(1 for _ in template_files())
    print(
        f"CSS classes: every nebula-* class used in a template is defined "
        f"({len(defined)} known, {len(still_missing)} baselined; "
        f"{templates} template(s), {files_read} stylesheet(s) read)."
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
