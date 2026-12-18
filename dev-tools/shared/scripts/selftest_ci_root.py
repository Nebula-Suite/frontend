#!/usr/bin/env python3
"""The CI-root dependency scan answers correctly on checkouts whose answer is known.

WHY THIS EXISTS

`build_ci_root.py` decides what a bare CI Magento root must additionally carry by scanning a
repository's module manifests. The scan is the part most likely to be subtly wrong, in exactly
the ways the estate has already paid for once each: a glob matching one module layout and
silently finding nothing in the other (nebula-dev-tools#6), dev requirements leaking into a
production surface, an exclusion prefix admitting what it should drop, or two declarations for
one package where one silently wins. Nothing would catch any of these, because a root built
from a wrong scan still builds; the failure arrives later as a phpstan class-not-found blamed
on the code (Nebula-Admin#182, defect five).

WHAT IT ASSERTS

Fixture checkouts with known requirements, in both layouts and in both at once. The layouts
are the manifest grain checked against the real estate repositories rather than assumed: per
module under code/ (Nebula-Admin), per package under packages/ (nebula-pro, nebula-storefront).
`require-dev` ignored; every exclusion class dropped (magento/*, qoliber/*, siteation/*, php, ext-*, lib-*);
the same package declared twice with one constraint deduplicating and with two constraints
intersecting (Composer AND, both kept in declaration order); and a checkout matching neither
layout refusing loudly rather than reporting a dependency-free repository.

Fixtures rather than real repositories on purpose: a real tree pinned here would fail the day
someone improves it, which trains people to edit the expectation.

Usage:  python3 scripts/selftest_ci_root.py
Exit:   0 when the scan answers as documented, 1 otherwise.
"""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
from pathlib import Path

SCRIPTS = Path(__file__).resolve().parent
sys.path.insert(0, str(SCRIPTS))

import build_ci_root  # noqa: E402

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}: expected {want!r}, got {got!r}")


def write_manifest(path: Path, require: dict[str, str], require_dev: dict[str, str] | None = None) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    body: dict[str, object] = {"name": f"fixture/{path.parent.name.lower()}", "require": require}
    if require_dev:
        body["require-dev"] = require_dev
    path.write_text(json.dumps(body))


def scan(checkout: Path) -> dict[str, list[str]]:
    return build_ci_root.scan_module_requirements(checkout)


def scan_as_process(checkout: Path) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        [sys.executable, str(SCRIPTS / "build_ci_root.py"), "--scan-only", str(checkout)],
        capture_output=True,
        text=True,
        check=False,
    )


with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)

    # ── The admin layout: code/<Vendor>/<Module>/composer.json ────────────────────────────
    admin = root / "admin-layout"
    write_manifest(
        admin / "code" / "Acme" / "Passkey" / "composer.json",
        {
            "php": "^8.3",
            "magento/framework": "~103.0.9",
            "web-auth/webauthn-lib": "^5.0",
            "ext-json": "*",
        },
        require_dev={"phpunit/phpunit": "^12.5"},
    )
    got = scan(admin)
    expect("admin layout finds the third-party package", got, {"web-auth/webauthn-lib": ["^5.0"]})

    # ── The pro layout: packages/<pkg>/composer.json, the package manifest ────────────────
    pro = root / "pro-layout"
    write_manifest(
        pro / "packages" / "module-a" / "composer.json",
        {"symfony/serializer": "^7.0", "lib-libxml": "*", "qoliber/nebula-core": "^1.0"},
    )
    got = scan(pro)
    expect("pro layout finds the third-party package", got, {"symfony/serializer": ["^7.0"]})

    # ── Both layouts in one checkout union, the nebula-dev-tools#6 asymmetry ──────────────
    both = root / "both-layouts"
    write_manifest(both / "code" / "Acme" / "One" / "composer.json", {"web-auth/cose-lib": "^4.0"})
    write_manifest(both / "packages" / "module-b" / "composer.json", {"symfony/clock": "^7.0"})
    got = scan(both)
    expect(
        "both layouts are unioned",
        got,
        {"web-auth/cose-lib": ["^4.0"], "symfony/clock": ["^7.0"]},
    )

    # ── require-dev never contributes ─────────────────────────────────────────────────────
    dev_only = root / "dev-only"
    write_manifest(
        dev_only / "code" / "Acme" / "Tested" / "composer.json",
        {"php": "^8.3"},
        require_dev={"web-auth/webauthn-lib": "^5.0"},
    )
    expect("require-dev is ignored", scan(dev_only), {})

    # ── Every exclusion class drops ───────────────────────────────────────────────────────
    excluded = root / "excluded"
    write_manifest(
        excluded / "code" / "Acme" / "Clean" / "composer.json",
        {
            "php": "^8.3",
            "php-64bit": "^8.3",
            "ext-intl": "*",
            "lib-openssl": "*",
            "magento/module-catalog": "^104.0",
            "qoliber/nebula-component": "^1.0",
            "siteation/theme-nft": "^2.0",
        },
    )
    expect("all exclusion classes drop", scan(excluded), {})

    # ── One package declared twice: same constraint dedups, different ones intersect ──────
    twice = root / "twice"
    write_manifest(twice / "code" / "Acme" / "First" / "composer.json", {"web-auth/webauthn-lib": "^5.0"})
    write_manifest(twice / "code" / "Acme" / "Second" / "composer.json", {"web-auth/webauthn-lib": "^5.0"})
    expect("same constraint dedups", scan(twice), {"web-auth/webauthn-lib": ["^5.0"]})

    conflict = root / "conflict"
    write_manifest(conflict / "code" / "Acme" / "First" / "composer.json", {"web-auth/webauthn-lib": "^5.0"})
    write_manifest(conflict / "code" / "Acme" / "Second" / "composer.json", {"web-auth/webauthn-lib": "^5.1"})
    got = scan(conflict)
    expect("different constraints are both kept", got, {"web-auth/webauthn-lib": ["^5.0", "^5.1"]})
    expect(
        "the merged constraint is Composer AND",
        build_ci_root.merged_constraint(got["web-auth/webauthn-lib"]),
        "^5.0 ^5.1",
    )

    # ── A checkout matching neither layout refuses; it is not dependency-free ─────────────
    wrong = root / "wrong-checkout"
    (wrong / "src").mkdir(parents=True)
    run = scan_as_process(wrong)
    expect("neither layout refuses with exit 1", run.returncode, 1)
    expect(
        "the refusal names both globs",
        all(glob in run.stderr for glob in build_ci_root.MODULE_MANIFEST_GLOBS),
        True,
    )
    expect("the refusal names the wrong-checkout reading", "wrong checkout" in run.stderr, True)

    # ── The platform-check floor is read correctly, and a too-new root is refused ─────────
    made_root = root / "made-root"
    check = made_root / "vendor" / "composer" / "platform_check.php"
    check.parent.mkdir(parents=True)
    check.write_text("<?php\n$issues[] = 'require a PHP version \">= 8.4.1\"';\n")
    expect("the platform floor is read from the check file", build_ci_root.root_php_floor(made_root), (8, 4))
    check.write_text("<?php\n$issues[] = 'require a PHP version \">= 8.3.0\"';\n")
    expect("a floor at the estate floor is acceptable", build_ci_root.root_php_floor(made_root) <= build_ci_root.ESTATE_PHP_FLOOR, True)
    expect("a missing check file reads as None", build_ci_root.root_php_floor(root / "no-such-root"), None)

    # ── The build php is the lowest supported formula when one exists (machine-dependent
    #    by nature, so asserted only where a formula is present at all) ──────────────────────
    if any((bin_dir / "php").is_file() for bin_dir in build_ci_root.SUPPORTED_PHP_BINS):
        selected = build_ci_root.select_build_php()
        lowest = next(b for b in build_ci_root.SUPPORTED_PHP_BINS if (b / "php").is_file())
        expect("the selected build php is the lowest present formula", selected, lowest / "php")

print(f"ci-root selftest: {cases} known-answer case(s) agree with the scan.")

if failures:
    print("ci-root selftest FAILED:", file=sys.stderr)
    for failure in failures:
        print(f"  {failure}", file=sys.stderr)
    sys.exit(1)
