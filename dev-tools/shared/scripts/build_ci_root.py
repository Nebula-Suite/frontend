#!/usr/bin/env python3
"""Build or complete a CI Magento root that carries a repository's own module dependencies.

    scripts/build_ci_root.py /path/to/ci-root /path/to/repository-checkout
    scripts/build_ci_root.py --scan-only /path/to/repository-checkout

Provisioning a machine therefore means two things, not one: run this script per machine, and
give the machine a `php` the script can find. Composer resolves `php` from PATH, and a Homebrew
box can carry only versioned formulas with nothing linked into /opt/homebrew/bin; the script
refuses up front and names the fix rather than letting create-project fail blaming `env`.

WHY THIS EXISTS

The PHP gates run against a bare Magento install (`composer create-project`, no database) named
by each runner's own NEBULA_MAGENTO_ROOT declaration. That root supplies Magento's classes and
nothing else. But the estate's modules declare third-party requirements of their own, resolved
on a development install because the modules arrive there through Composer path repositories,
and absent from a bare root because nothing ever asked for them. Nebula-Admin's first genuinely
bootstrapped phpstan run measured the result: 68 errors, every one a missing NebulaPasskey
dependency (`web-auth/webauthn-lib`, `symfony/serializer`, `cose`), none of them about the code
(Nebula-Admin#182, defect five of five, all five in the plumbing).

This script closes the gap from the repository's own manifests rather than from a maintained
list. A list is the tribal knowledge relocated into a file, not removed; a scan cannot forget a
dependency without the gate failing loudly on exactly the missing class, which is today's
behaviour and therefore the worst case.

WHAT IT DOES

1. The root. Absent: `composer create-project` from the Mage-OS mirror (mirror.mage-os.org,
   the verbatim mirror of repo.magento.com; repo.mage-os.org is the separate Mage-OS
   distribution and does not carry `magento/project-community-edition`), credential-free the
   same way magento2-frontend-compat-report's CI proved, then `composer
   install` with plugins allowed (the root is a throwaway analysis fixture built from one
   trusted mirror, not a store). Present: both markers (`vendor/autoload.php`, `app/etc`) are
   required, and anything else is refused loudly — a half-built or foreign directory measured
   quietly would answer for an install nobody chose.

2. The scan. Every module manifest in BOTH estate layouts: per-module manifests at
   `code/*/*/composer.json` (Nebula-Admin, 27 of them) and package manifests at
   `packages/*/composer.json` (nebula-pro, nebula-storefront). The same asymmetry that let the
   bootstrap register zero namespaces from a nebula-pro worktree and say nothing
   (nebula-dev-tools#6) — note the manifest grain differs from the module-directory grain that
   bootstrap globs, which is why these globs were checked against every estate repository
   rather than copied from it. A scan matching NO manifest in either layout refuses, naming
   both globs: that is a wrong checkout, not a repository with no dependencies. `require` only, never `require-dev`: the gates
   analyse the modules' production surface. Excluded: `magento/*` (the root already is one),
   the estate's own packages (`qoliber/*`, `siteation/*`), and platform pseudo-packages
   (`php`, `php-64bit`, `ext-*`, `lib-*`, `composer-*`).

3. The require. One `composer require` in the root for whatever the scan found that the root's
   manifest does not already carry at the same constraint. Two modules declaring different
   constraints for one package intersect (Composer's own AND, space-joined): the resolver
   either finds a version both accept or fails naming the package, which is a real conflict
   surfaced rather than one declaration silently winning. Re-running against an up-to-date
   root requires nothing and says so: idempotence is what makes this safe to run on every
   provisioning, not only the first.

Output is deliberately loud: what was scanned, found, excluded, already present, and required,
so a wrong path or an empty scan is read in the log rather than inferred from a later failure.

`--scan-only` prints the union for a checkout and touches nothing; it exists so the dependency
surface of a repository can be inspected (and quoted in reviews) without a root at hand.

Exit: 0 when the root carries everything the scan found (or --scan-only), 1 otherwise.
"""

from __future__ import annotations

import json
import os
import re
import shutil
import subprocess
import sys
from pathlib import Path

MIRROR = "https://mirror.mage-os.org/"
PROJECT = "magento/project-community-edition"
# Drop the predis ids once Magento 2.4.10 is out.
IGNORED_ADVISORIES = ["PKSA-f9j7-4qg7-xnh7", "PKSA-b567-hr8h-6y87", "PKSA-xn7j-m1zk-v6f1", "PKSA-hqv4-17sz-1xjt", "PKSA-9dc3-9gw5-3ypy", "PKSA-b9nx-czcm-7mvn"]
DEFAULT_MAGENTO = "2.4.9"

# Module manifests live in one of two layouts, and both are always scanned; see the docstring.
MODULE_MANIFEST_GLOBS = ("code/*/*/composer.json", "packages/*/composer.json")

# Requirements the root must not be asked for: Magento itself, the estate's own packages, and
# Composer platform pseudo-packages, which name the interpreter rather than installable code.
EXCLUDED_PREFIXES = ("magento/", "qoliber/", "siteation/", "ext-", "lib-", "composer-")
EXCLUDED_EXACT = {"php", "php-64bit", "composer"}


def fail(message: str) -> "sys.NoReturn":
    print(f"build_ci_root: {message}", file=sys.stderr)
    sys.exit(1)


def is_excluded(package: str) -> bool:
    lowered = package.lower()
    return lowered in EXCLUDED_EXACT or lowered.startswith(EXCLUDED_PREFIXES)


def scan_module_requirements(checkout: Path) -> dict[str, list[str]]:
    """Union of third-party `require` entries across both module layouts.

    Returns {package: [constraint, ...]} with constraints deduplicated in first-seen order.
    Refuses (via fail) when neither glob matches a single manifest: a checkout with no module
    manifests is the wrong directory, not a dependency-free repository.
    """
    manifests: list[Path] = []
    for pattern in MODULE_MANIFEST_GLOBS:
        manifests.extend(sorted(checkout.glob(pattern)))

    if not manifests:
        fail(
            f"no module manifest matched {' or '.join(MODULE_MANIFEST_GLOBS)} under {checkout}. "
            "That is a wrong checkout, not a repository without dependencies."
        )

    found: dict[str, list[str]] = {}
    for manifest in manifests:
        try:
            declared = json.loads(manifest.read_text()).get("require", {})
        except (OSError, json.JSONDecodeError) as error:
            fail(f"{manifest}: unreadable manifest ({error})")
        for package, constraint in declared.items():
            if is_excluded(package):
                continue
            constraints = found.setdefault(package, [])
            if constraint not in constraints:
                constraints.append(constraint)

    print(f"scanned {len(manifests)} module manifest(s) under {checkout}")
    return found


def merged_constraint(constraints: list[str]) -> str:
    """Composer's AND: every declaring module's constraint must hold, or the resolver says why."""
    return " ".join(constraints)


# Ordered lowest first, and the order is load-bearing: Composer writes the root's
# platform_check.php against the PHP that resolved it, and a root resolved under 8.4 REFUSES
# to load under 8.3 while the reverse loads fine. One root serves every matrix leg only when
# it is built against the estate's floor. Measured on the M5: a root provisioned by hand with
# 8.4 on PATH gave phpstan its first genuine green on the 8.4 leg and made the 8.3 leg unable
# to load the root at all.
SUPPORTED_PHP_BINS = (
    Path("/opt/homebrew/opt/php@8.3/bin"),
    Path("/opt/homebrew/opt/php@8.4/bin"),
)
ESTATE_PHP_FLOOR = (8, 3)


def select_build_php() -> Path:
    """Composer shells out to `env php`, so the builder chooses which php that is rather than
    inheriting the machine's PATH. The lowest supported formula wins (see SUPPORTED_PHP_BINS).
    Ambient `php` is a fallback only when its major.minor IS the floor, because a root built
    against anything newer silently excludes the older matrix legs, and 8.5 is a version the
    estate has never measured against. A machine without any acceptable php is refused naming
    the install, the failure measured on the M5 where create-project blamed `env` instead."""
    for candidate in SUPPORTED_PHP_BINS:
        if (candidate / "php").is_file():
            return candidate / "php"
    ambient = shutil.which("php")
    if ambient:
        probe = subprocess.run(
            [ambient, "-r", 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'],
            capture_output=True, text=True, check=False,
        )
        if probe.returncode == 0 and probe.stdout.strip() == ".".join(map(str, ESTATE_PHP_FLOOR)):
            return Path(ambient)
        fail(
            f"the only findable php is {ambient} ({probe.stdout.strip() or 'unreadable'}), which is not the "
            f"estate floor {'.'.join(map(str, ESTATE_PHP_FLOOR))}. A root resolved under a newer PHP refuses "
            "to load under older matrix legs. Install the floor: brew install php@8.3"
        )
    fail("no usable php found for building the root. Install the estate floor: brew install php@8.3")


def build_env() -> dict[str, str]:
    php = select_build_php()
    env = dict(os.environ)
    env["PATH"] = f"{php.parent}:{env.get('PATH', '')}"
    print(f"building with php {php} (the lowest supported version, so every matrix leg can load the root)")
    return env


def root_php_floor(root: Path) -> tuple[int, int] | None:
    """The floor Composer wrote into the root's platform check, or None when unreadable."""
    check = root / "vendor" / "composer" / "platform_check.php"
    try:
        match = re.search(r'>=\s*([0-9]+)\.([0-9]+)', check.read_text())
    except OSError:
        return None
    return (int(match.group(1)), int(match.group(2))) if match else None


def composer(root: Path, *args: str) -> None:
    command = ["composer", *args, "--no-interaction"]
    result = subprocess.run(command, cwd=root, check=False, env=build_env())
    if result.returncode != 0:
        fail(f"`{' '.join(command)}` failed in {root} (exit {result.returncode})")


def ensure_root(root: Path, magento_version: str) -> None:
    autoload = root / "vendor" / "autoload.php"
    app_etc = root / "app" / "etc"

    if root.exists():
        if autoload.is_file() and app_etc.is_dir():
            floor = root_php_floor(root)
            if floor and floor > ESTATE_PHP_FLOOR:
                fail(
                    f"{root} exists but its platform check requires PHP >= {floor[0]}.{floor[1]}, above the "
                    f"estate floor {'.'.join(map(str, ESTATE_PHP_FLOOR))} — it was resolved under a newer PHP "
                    "and older matrix legs cannot load it. Remove it and re-run; the builder will resolve it "
                    "against the floor."
                )
            print(f"root {root} exists and carries both markers; reusing it")
            return
        fail(
            f"{root} exists but is not a Magento root (needs vendor/autoload.php and app/etc). "
            "Refusing to build into it: a half-built or foreign directory measured quietly "
            "would answer for an install nobody chose. Remove it or point at another path."
        )

    print(f"creating bare Magento {magento_version} at {root} from {MIRROR}")
    result = subprocess.run(
        env=build_env(),
        args=[
            "composer",
            "create-project",
            f"--repository-url={MIRROR}",
            f"{PROJECT}={magento_version}",
            str(root),
            "--no-install",
            "--no-interaction",
        ],
        check=False,
    )
    if result.returncode != 0:
        fail(f"composer create-project failed (exit {result.returncode})")

    # The project skeleton requires Composer plugins (installers, the audit plugin) to lay out
    # a working root. Allowing them wholesale is acceptable here and only here: the root is a
    # throwaway analysis fixture whose every package comes from the one mirror named above.
    composer(root, "config", "allow-plugins", "true")
    # Magento 2.4.9 requires predis ^2.0 and laminas-filter ^2.33, and Composer blocks every
    # release of both for advisories that have no fixed 2.x. Ignored by ID, in this throwaway root
    # only, so block-insecure stays on for everything else. Owner call, nebula-dev-tools#69.
    composer(root, "config", "--json", "policy.advisories.ignore-id", json.dumps(IGNORED_ADVISORIES))
    composer(root, "install", "--no-dev")

    if not ((root / "vendor" / "autoload.php").is_file() and (root / "app" / "etc").is_dir()):
        fail(f"{root} was created but the markers did not appear; the install did not complete")


def existing_requirements(root: Path) -> dict[str, str]:
    try:
        return json.loads((root / "composer.json").read_text()).get("require", {})
    except (OSError, json.JSONDecodeError) as error:
        fail(f"{root}/composer.json: unreadable ({error})")


def main(argv: list[str]) -> int:
    args = list(argv)
    magento_version = DEFAULT_MAGENTO
    if "--magento-version" in args:
        at = args.index("--magento-version")
        try:
            magento_version = args[at + 1]
        except IndexError:
            fail("--magento-version needs a value")
        del args[at : at + 2]

    scan_only = "--scan-only" in args
    if scan_only:
        args.remove("--scan-only")

    if scan_only and len(args) == 1:
        checkout = Path(args[0]).resolve()
    elif not scan_only and len(args) == 2:
        root, checkout = Path(args[0]).expanduser().resolve(), Path(args[1]).resolve()
    else:
        print(__doc__.split("\n\n")[0], file=sys.stderr)
        return 1

    if not checkout.is_dir():
        fail(f"checkout {checkout} is not a directory")

    requirements = scan_module_requirements(checkout)
    if not requirements:
        print("0 third-party requirements found; the root needs nothing from this repository")
        return 0

    print(f"{len(requirements)} third-party requirement(s) found:")
    for package in sorted(requirements):
        print(f"  {package}: {merged_constraint(requirements[package])}")

    if scan_only:
        return 0

    ensure_root(root, magento_version)

    present = existing_requirements(root)
    missing = {
        package: merged_constraint(constraints)
        for package, constraints in requirements.items()
        if present.get(package) != merged_constraint(constraints)
    }

    if not missing:
        print("root already carries every scanned requirement; nothing to require")
        return 0

    print(f"requiring {len(missing)} package(s) into {root}:")
    for package in sorted(missing):
        print(f"  {package}:{missing[package]}")
    composer(root, "require", *(f"{p}:{c}" for p, c in sorted(missing.items())))

    print(f"root {root} now carries the scanned requirements of {checkout}")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
