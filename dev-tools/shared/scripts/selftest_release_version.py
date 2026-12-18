#!/usr/bin/env python3
"""The intended release comes from the consumer's root manifest and every package must agree with it and with the release tag.

Usage:  python3 scripts/selftest_release_version.py
Exit:   0 when the rule answers as documented, 1 otherwise.
"""

from __future__ import annotations

import json
import sys
import tempfile
from pathlib import Path

# Beside this package in nebula-dev-tools, or in the consumer's own dev-tools/ when the package is a copy.
for _base in (*Path(__file__).resolve().parents, Path.cwd() / "dev-tools"):
    for _dir in (_base / "admin", _base):
        if (_dir / "release_version.py").is_file():
            sys.path.insert(0, str(_dir))
            break
    else:
        continue
    break

from release_version import intended_release, release_problems  # noqa: E402

failures: list[str] = []
CASES = 0


def expect(name: str, actual: object, expected: object) -> None:
    global CASES
    CASES += 1
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def package(release: str | None, version: str | None = None) -> dict:
    config: dict = {"extra": {"nebula-release": release}} if release else {}
    if version:
        config["version"] = version
    return config


def root_with(config: dict) -> Path:
    directory = Path(tempfile.mkdtemp())
    (directory / "composer.json").write_text(json.dumps(config))
    return directory


expect("the root manifest names the release", intended_release(root_with(package("1.4.0"))), "1.4.0")
expect("a later release needs no gate change", intended_release(root_with(package("2.0.0"))), "2.0.0")
for label, config in (("no extra", {}), ("an empty release", package("")), ("a non string release", {"extra": {"nebula-release": 1.4}})):
    try:
        intended_release(root_with(config))
        expect(f"{label} in the root is refused", "accepted", "RuntimeError")
    except RuntimeError:
        pass

expect("no tag, package agrees", release_problems("m", package("1.4.0", "1.4.0"), "1.4.0"), [])
expect("1.4.0 tag matches", release_problems("m", package("1.4.0", "1.4.0"), "1.4.0", "1.4.0"), [])
expect("a package left on the old release fails", len(release_problems("m", package("1.3.0", "1.4.0"), "1.4.0")), 1)
expect("a package with no release fails", len(release_problems("m", package(None, "1.4.0"), "1.4.0")), 1)
expect("tag mismatch fails on release and on version", len(release_problems("m", package("1.4.0", "1.4.0"), "1.4.0", "1.5.0")), 2)
expect("tag mismatch with the old release also fails the root check", len(release_problems("m", package("1.3.0"), "1.4.0", "1.4.0")), 2)
expect("the tag message is kept", "intended release does not match tag 1.4.0" in release_problems("m", package("1.3.0"), "1.4.0", "1.4.0")[0], True)
expect("a package without a version is not forced to declare one", release_problems("m", package("1.4.0"), "1.4.0", "1.4.0"), [])

if failures:
    print("release version selftest FAILED:")
    print("\n".join(failures))
    sys.exit(1)
print(f"release version selftest: {CASES} known-answer case(s) agree with the rule.")
