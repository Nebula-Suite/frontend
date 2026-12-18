#!/usr/bin/env python3
"""The release licence rule holds the NCL for `proprietary` and gives nebula/admin the dual OSL-3.0 and AFL-3.0 licence.

Usage:  python3 scripts/selftest_release_licence.py
Exit:   0 when the rule answers as documented, 1 otherwise.
"""

from __future__ import annotations

import sys
from pathlib import Path

# Beside this package in nebula-dev-tools, or in the consumer's own dev-tools/ when the package is a copy.
for _base in (*Path(__file__).resolve().parents, Path.cwd() / "dev-tools"):
    for _dir in (_base / "admin", _base):
        if (_dir / "release_licence.py").is_file():
            sys.path.insert(0, str(_dir))
            break
    else:
        continue
    break

from release_licence import licence_problems  # noqa: E402

NCL = "Nebula Community License text"
failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


DUAL = ["OSL-3.0", "AFL-3.0"]
REAL_TEXT = 'Nebula Admin is free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses.'
DUAL_TEXT = "Dual licensed under OSL-3.0 and AFL-3.0"

expect("proprietary with the NCL passes", licence_problems("proprietary", NCL, NCL, "nebula/pro"), [])
expect("proprietary with other text fails", len(licence_problems("proprietary", DUAL_TEXT, NCL, "nebula/pro")), 1)
expect("the dual licence passes for nebula/admin", licence_problems(DUAL, DUAL_TEXT, NCL, "nebula/admin"), [])
expect("the real admin LICENSE.md wording passes", licence_problems(DUAL, REAL_TEXT, NCL, "nebula/admin"), [])
expect("LICENSE.md naming only OSL 3.0 fails", len(licence_problems(DUAL, "free under the OSL 3.0 licence", NCL, "nebula/admin")), 1)
expect("proprietary is refused for nebula/admin", len(licence_problems("proprietary", NCL, NCL, "nebula/admin")), 2)
expect("To-Do is refused for nebula/admin", len(licence_problems("To-Do", "To-Do", NCL, "nebula/admin")), 2)
expect("one of the pair is refused for nebula/admin", len(licence_problems(["OSL-3.0"], DUAL_TEXT, NCL, "nebula/admin")), 1)
expect("the pair in another order is refused", len(licence_problems(["AFL-3.0", "OSL-3.0"], DUAL_TEXT, NCL, "nebula/admin")), 1)
expect("LICENSE.md naming only one licence fails", len(licence_problems(DUAL, "OSL-3.0 only", NCL, "nebula/admin")), 1)
expect("a missing licence is refused for nebula/admin", len(licence_problems(None, DUAL_TEXT, NCL, "nebula/admin")), 1)
expect("the dual licence is refused for another repository", len(licence_problems(DUAL, DUAL_TEXT, NCL, "nebula/pro")), 2)
expect("the dual licence is refused when the repository is unknown", len(licence_problems(DUAL, DUAL_TEXT, NCL, None)), 2)

if failures:
    print("release licence selftest FAILED:")
    print("\n".join(failures))
    sys.exit(1)
print("release licence selftest: 13 known-answer case(s) agree with the rule.")
