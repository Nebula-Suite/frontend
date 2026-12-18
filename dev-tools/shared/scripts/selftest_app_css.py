#!/usr/bin/env python3
"""The app-css baseline extractor answers correctly on stylesheets whose answer is known.

WHY THIS EXISTS

`check_app_css_baseline.py` used to extract "classes" with a dot-token regex over the whole
stylesheet, so decimal fractions inside declaration VALUES were recorded as class names:
`padding:.018rem` read as class `018`, `url(font.woff2)` as `woff2`, `www.w3.org` as `org`.
Nebula-Admin's baseline accumulated 136 such phantoms — just under 7.5% of it — and the gate
then fired on numbers whenever a PR legitimately removed the declaration they were harvested
from (#23, found on Nebula-Admin#217). The extractor now reads selector positions only, and
this pins both directions: a decimal in a value must not be recorded, and a class that occurs
ONLY inside a value or a comment must not satisfy the baseline.

Fixtures rather than a real stylesheet on purpose, the same reason the other selftests give:
a real build pinned here fails the day someone improves it.

Usage:  python3 scripts/selftest_app_css.py
Exit:   0 when the check answers as documented, 1 otherwise.
"""

from __future__ import annotations

import hashlib
import json
import subprocess
import sys
import tempfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
CHECK = HERE / "check_app_css_baseline.py"

BUILT = "design/adminhtml/Nebula/backend/web/css/dist/app.css"
BASELINE = "dev-tools/app-css-baseline.json"

failures: list[str] = []


def run(css: str, classes: list[str]) -> subprocess.CompletedProcess[str]:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        built = root / BUILT
        built.parent.mkdir(parents=True, exist_ok=True)
        built.write_text(css)
        baseline = root / BASELINE
        baseline.parent.mkdir(parents=True, exist_ok=True)
        raw = built.read_bytes()
        baseline.write_text(json.dumps({
            "classes": classes,
            "bytes": len(raw),
            "sha256": hashlib.sha256(raw).hexdigest(),
        }))

        return subprocess.run(
            [sys.executable, str(CHECK), str(root)],
            capture_output=True,
            text=True,
        )


def expect(name: str, result: subprocess.CompletedProcess[str], code: int, contains: str = "") -> None:
    output = result.stdout + result.stderr
    if result.returncode != code:
        failures.append(f"{name}: exit {result.returncode}, expected {code}\n{output}")
        return
    if contains and contains not in output:
        failures.append(f"{name}: output lacks {contains!r}\n{output}")


# The stylesheet every case shares: real selectors (escaped dot, escaped leading digit, a
# selector inside @media), plus every phantom shape the old extractor harvested — decimals in
# values, a URL, a font format, a dotted name inside a comment and inside a string value.
CSS = (
    "/* tailwindcss vX; .only-in-comment would have matched */"
    ".px-2\\.5{padding:.625rem}"
    ".\\32 xl\\:flex{display:flex}"
    "@media (min-width:640px){.sm\\:m-0\\.5{margin:.125rem;letter-spacing:-.025em}}"
    "@keyframes spin{0%{opacity:.018}to{transform:rotate(360deg)}}"
    ".card{width:3.40282e38px;background:url(https://www.w3.org/x/font.woff2)}"
    '.note:before{content:".only-in-value"}'
)

REAL = ["px-2.5", "2xl:flex", "sm:m-0.5", "card", "note"]

# A clean baseline passes, and none of the value fragments is needed to make it pass.
expect("real selectors satisfy the baseline", run(CSS, REAL), 0)

# The pinning case: a decimal harvested from a declaration value must not be a recorded class,
# so a baseline that still carries one FAILS naming it — the stale entry is surfaced for a
# deliberate regeneration rather than silently kept alive.
expect("a value decimal is not a class", run(CSS, [*REAL, "018"]), 1, ".018")
expect("a font format is not a class", run(CSS, [*REAL, "woff2"]), 1, ".woff2")
expect("a URL fragment is not a class", run(CSS, [*REAL, "org"]), 1, ".org")

# Occurrence inside a comment or a string value must not satisfy the baseline: the old
# extractor passed both, which is how a retired class could look alive.
expect("a comment occurrence does not satisfy", run(CSS, [*REAL, "only-in-comment"]), 1, ".only-in-comment")
expect("a string-value occurrence does not satisfy", run(CSS, [*REAL, "only-in-value"]), 1, ".only-in-value")

# The gate's actual job still works: a genuinely un-emitted class is reported as lost.
expect("a lost class still fails", run(CSS, [*REAL, "gone-forever"]), 1, ".gone-forever")

if failures:
    print("app-css selftest FAILED:", file=sys.stderr)
    for failure in failures:
        print(f"\n  {failure}", file=sys.stderr)
    sys.exit(1)

print("app-css selftest: 7 known-answer case(s) agree with the check.")
