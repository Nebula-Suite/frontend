#!/usr/bin/env python3
"""Module discovery answers about every layout the estate ships, on trees with known defects.

WHY THIS EXISTS

`check_module_tests` found a repository's modules by regexing its ROOT registration.php for
`code/<Vendor>/<Module>/registration.php`. That is one of three layouts. In both monorepos it
matched nothing, so the floor reported:

    module test floor: 0 registered module(s), every one has a unit test.

True, green, and about no modules at all. Measured before the fix: nebula-storefront 0 (6 modules on
disk), nebula-pro 0 (13 on disk), Nebula-Admin 25. The floor covered 25 of 44 estate modules while
reporting success everywhere (#45).

`check_registration` had the same assumption and the opposite symptom: it built `root / "code"` and
iterated it with no existence check, so in a self-registering layout it raised FileNotFoundError and
the runner reported the traceback as a FAIL. Honest, and still the wrong answer.

A direction that has never been observed to fire is inert, so every case here is a tree built with
its answer known before the check runs, and each layout is exercised separately.

Usage:  python3 scripts/selftest_module_discovery.py
Exit:   0 when both checks answer as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import check_composer_manifests  # noqa: E402
import check_module_tests  # noqa: E402
import check_registration  # noqa: E402
import check_splits  # noqa: E402

LOADER = """<?php
use Magento\\Framework\\Component\\ComponentRegistrar;
require __DIR__ . '/code/{vendor}/{module}/registration.php';
"""

SELF = """<?php
use Magento\\Framework\\Component\\ComponentRegistrar;
ComponentRegistrar::register(ComponentRegistrar::MODULE, '{vendor}_{module}', __DIR__);
"""

THEME = """<?php
use Magento\\Framework\\Component\\ComponentRegistrar;
ComponentRegistrar::register(ComponentRegistrar::THEME, 'frontend/{vendor}/{name}', __DIR__);
"""

QUALIFIED = """<?php
\\Magento\\Framework\\Component\\ComponentRegistrar::register(
    \\Magento\\Framework\\Component\\ComponentRegistrar::MODULE,
    '{vendor}_{module}',
    __DIR__
);
"""

UNKNOWN = """<?php
// Registers through a mechanism this check has never been taught.
register_component('Qoliber_Mystery', __DIR__);
"""

failures: list[str] = []


def write(path: Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)


def module(at: Path, *, tested: bool) -> None:
    """A module directory with one PHP file, and a unit test only when asked for."""
    write(at / "Model" / "Thing.php", "<?php\nclass Thing {}\n")
    if tested:
        write(at / "Test" / "Unit" / "Model" / "ThingTest.php", "<?php\nclass ThingTest {}\n")


def run(check, root: Path) -> tuple[int, str]:
    """Run a check, turning a crash into a reportable answer rather than a dead suite.

    A check that raises is exactly one of the defects under test here, and a selftest that dies on
    the first traceback reports nothing about the cases after it. `code` is None when the check
    raised, which no expectation matches, so the case fails and the run continues.
    """
    out, err = io.StringIO(), io.StringIO()
    try:
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            code = check.main(root.resolve())
    except Exception as raised:  # noqa: BLE001 — the crash IS the result being measured
        return None, f"{out.getvalue()}{err.getvalue()}{type(raised).__name__}: {raised}"
    return code, out.getvalue() + err.getvalue()


def expect(label: str, got, want) -> None:
    if got != want:
        failures.append(f"  {label}: expected {want!r}, got {got!r}")


def expect_says(label: str, text: str, phrase: str) -> None:
    if phrase not in text:
        failures.append(f"  {label}: expected the output to say {phrase!r}. It said:\n{text}")


def case(name: str):
    """A repository alone under its own parent, so the estate sweep finds no siblings."""
    holder = tempfile.TemporaryDirectory()
    root = Path(holder.name) / "parent" / name
    root.mkdir(parents=True)
    write(root / "composer.json", '{"name": "qoliber/%s"}\n' % name)
    return holder, root


# ---------------------------------------------------------------- module-tests, three layouts

def loader_layout_is_read() -> None:
    holder, root = case("admin-shape")
    with holder:
        write(root / "registration.php", LOADER.format(vendor="Qoliber", module="Alpha"))
        module(root / "code" / "Qoliber" / "Alpha", tested=True)

        code, text = run(check_module_tests, root)
        expect("loader layout passes", code, 0)
        expect_says("loader layout counts the module", text, "1 registered module(s)")


def monorepo_with_code_is_read() -> None:
    holder, root = case("pro-shape")
    with holder:
        for name, vendor, mod in (("module-a", "Qoliber", "Aye"), ("module-b", "Qoliber", "Bee")):
            package = root / "packages" / name
            write(package / "composer.json", '{"name": "qoliber/%s"}\n' % name)
            write(package / "registration.php", LOADER.format(vendor=vendor, module=mod))
            module(package / "code" / vendor / mod, tested=True)

        code, text = run(check_module_tests, root)
        expect("monorepo-with-code passes", code, 0)
        expect_says("monorepo-with-code counts both", text, "2 registered module(s)")


def self_registering_is_read() -> None:
    holder, root = case("frontend-shape")
    with holder:
        package = root / "packages" / "magento2-thing"
        write(package / "composer.json", '{"name": "nebula/magento2-thing"}\n')
        write(package / "registration.php", SELF.format(vendor="Siteation", module="Thing"))
        module(package, tested=True)

        code, text = run(check_module_tests, root)
        expect("self-registering passes", code, 0)
        expect_says("self-registering counts the module", text, "1 registered module(s)")


def self_registering_untested_is_named() -> None:
    """The reverse direction, in the layout the inert version could not see at all."""
    holder, root = case("frontend-untested")
    with holder:
        package = root / "packages" / "magento2-bare"
        write(package / "composer.json", '{"name": "nebula/magento2-bare"}\n')
        write(package / "registration.php", SELF.format(vendor="Siteation", module="Bare"))
        module(package, tested=False)

        code, text = run(check_module_tests, root)
        expect("untested self-registering module fails", code, 1)
        expect_says("the untested module is named", text, "Siteation_Bare")


def a_siteation_package_is_foreign_to_the_floor() -> None:
    """Owner, 2026-10-07: siteation/ modules are third party, so no unit test floor applies."""
    holder, root = case("foreign-package")
    with holder:
        package = root / "packages" / "magento2-foreign"
        write(package / "composer.json", '{"name": "siteation/magento2-foreign"}\n')
        write(package / "registration.php", SELF.format(vendor="Siteation", module="Foreign"))
        module(package, tested=False)

        code, text = run(check_module_tests, root)
        expect("an untested siteation/ package passes the floor", code, 0)
        expect_says("and is not counted", text, "0 registered module(s)")


def a_siteation_root_is_foreign_to_the_floor() -> None:
    holder, root = case("foreign-root")
    with holder:
        write(root / "composer.json", '{"name": "siteation/magento2-seed"}\n')
        write(root / "registration.php", SELF.format(vendor="Siteation", module="Seed"))
        module(root, tested=False)

        code, text = run(check_module_tests, root)
        expect("an untested siteation/ root passes the floor", code, 0)


def a_fully_qualified_registrar_is_read() -> None:
    """The estate ships this spelling: Nebula-Admin's Nebula_Theme writes both halves qualified."""
    holder, root = case("qualified-shape")
    with holder:
        package = root / "packages" / "magento2-qualified"
        write(package / "composer.json", '{"name": "nebula/magento2-qualified"}\n')
        write(package / "registration.php", QUALIFIED.format(vendor="Siteation", module="Qualified"))
        module(package, tested=True)

        code, text = run(check_module_tests, root)
        expect("a fully qualified registrar is read", code, 0)
        expect_says("it counts the module", text, "1 registered module(s)")


def a_vendored_test_does_not_satisfy_the_floor() -> None:
    """In the self-registering layout the module dir IS the package root, so rglob reaches vendor/."""
    holder, root = case("vendored-test")
    with holder:
        package = root / "packages" / "magento2-borrowed"
        write(package / "composer.json", '{"name": "nebula/magento2-borrowed"}\n')
        write(package / "registration.php", SELF.format(vendor="Siteation", module="Borrowed"))
        module(package, tested=False)
        write(package / "vendor" / "someone" / "else" / "Test" / "Unit" / "TheirTest.php",
              "<?php\nclass TheirTest {}\n")

        code, text = run(check_module_tests, root)
        expect("a vendored test does not count as the module's own", code, 1)
        expect_says("the untested module is still named", text, "Siteation_Borrowed")


def themes_are_not_modules() -> None:
    holder, root = case("themes-only")
    with holder:
        package = root / "packages" / "magento2-theme"
        write(package / "composer.json", '{"name": "nebula/magento2-theme"}\n')
        write(package / "registration.php", THEME.format(vendor="Siteation", name="Nft"))

        code, text = run(check_module_tests, root)
        expect("a themes-only repository is not a failure", code, 0)
        expect_says("themes count as no modules", text, "0 registered module(s)")


def an_unreadable_shape_fails_loudly() -> None:
    holder, root = case("unknown-shape")
    with holder:
        package = root / "packages" / "mystery"
        write(package / "composer.json", '{"name": "qoliber/mystery"}\n')
        write(package / "registration.php", UNKNOWN)

        code, text = run(check_module_tests, root)
        expect("an unreadable registration fails", code, 1)
        expect_says("the unreadable file is named", text, "mystery/registration.php")
        expect_says("blindness is stated, not silent", text, "match no shape this check knows")


# ---------------------------------------------------------------- registration, two layouts

def registration_answers_without_code_dir() -> None:
    holder, root = case("self-registering-component")
    with holder:
        write(root / "registration.php", SELF.format(vendor="Siteation", module="Thing"))

        code, text = run(check_registration, root)
        expect("self-registering component does not crash", code, 0)
        expect_says("it names what it registered", text, "Siteation_Thing")
        expect_says("it states why the loader question cannot apply", text, "no loader to drift from")


def registration_still_reads_a_loader() -> None:
    holder, root = case("loader-component")
    with holder:
        write(root / "registration.php", LOADER.format(vendor="Qoliber", module="Alpha"))
        write(root / "code" / "Qoliber" / "Alpha" / "registration.php", "<?php\n")

        code, text = run(check_registration, root)
        expect("loader layout still answers", code, 0)
        expect_says("loader layout reports parity", text, "registration.php parity")


def registration_reports_an_unregistered_module() -> None:
    """The loader direction must still fire, so the fix did not soften it."""
    holder, root = case("loader-drift")
    with holder:
        write(root / "registration.php", LOADER.format(vendor="Qoliber", module="Alpha"))
        write(root / "code" / "Qoliber" / "Alpha" / "registration.php", "<?php\n")
        write(root / "code" / "Qoliber" / "Forgotten" / "registration.php", "<?php\n")

        code, text = run(check_registration, root)
        expect("a module missing from the loader fails", code, 1)
        expect_says("the forgotten module is named", text, "Qoliber_Forgotten")


def the_crud_fixture_is_exempt_where_it_lives() -> None:
    """The free admin's CRUD fixture is unregistered on purpose, and only there (#60)."""
    holder, root = case("free-admin")
    with holder:
        write(root / "composer.json", '{"name": "nebula/admin"}')
        write(root / "registration.php", LOADER.format(vendor="Nebula", module="Alpha"))
        write(root / "code" / "Nebula" / "Alpha" / "registration.php", "<?php\n")
        write(root / "code" / "Nebula" / "CrudFixture" / "registration.php", "<?php\n")

        code, text = run(check_registration, root)
        expect("the free admin's unregistered CRUD fixture passes", code, 0)


def a_vanished_crud_fixture_is_stale_in_its_owner() -> None:
    holder, root = case("free-admin-without-fixture")
    with holder:
        write(root / "composer.json", '{"name": "nebula/admin"}')
        write(root / "registration.php", LOADER.format(vendor="Nebula", module="Alpha"))
        write(root / "code" / "Nebula" / "Alpha" / "registration.php", "<?php\n")

        code, text = run(check_registration, root)
        expect("a vanished exemption fails in the package that owns it", code, 1)
        expect_says("the stale exemption is named", text, "Nebula_CrudFixture")


def mirror_checkout(name: str, origin: str):
    """An untested, admin-rendering module whose checkout pushes to `origin`."""
    holder, root = case(name)
    write(root / "composer.json", '{"name": "nebula/module-ui-bridge", "require": {"php": "~8.3.0"}}\n')
    write(root / "registration.php", SELF.format(vendor="Nebula", module="UiBridge"))
    write(root / "view" / "adminhtml" / "templates" / "bridge.phtml", "<div></div>\n")
    module(root, tested=False)
    subprocess.run(["git", "init", "-q"], cwd=root, check=True, capture_output=True)
    subprocess.run(["git", "remote", "add", "origin", origin], cwd=root, check=True, capture_output=True)
    return holder, root


def a_declared_mirror_is_outside_the_floor_and_the_manifest_gate() -> None:
    """Siteation/module-nebula-ui-bridge is read-only: nothing can be added there to satisfy a gate."""
    holder, root = mirror_checkout("mirror", "git@github.com:Siteation/module-nebula-ui-bridge.git")
    with holder:
        code, text = run(check_module_tests, root)
        expect("an untested declared mirror passes the floor", code, 0)
        expect_says("and is named as a mirror", text, "read-only mirror")

        if shutil.which("composer"):
            code, text = run(check_composer_manifests, root)
            expect("a declared mirror is not held to the manifest contract", code, 0)
            expect_says("and the manifest gate says why", text, "read-only mirror")


def every_gate_that_drops_a_mirror_says_so() -> None:
    """A gate that walks packages_in drops a mirror root; it must still print the `skip:` line."""
    holder, root = mirror_checkout("mirror-walk", "git@github.com:Siteation/module-nebula-ui-bridge.git")
    with holder:
        code, text = run(check_splits, root)
        expect("splits passes on a declared mirror", code, 0)
        expect_says("and splits says why", text, "skip: mirror-walk is a read-only mirror")

        done = subprocess.run([sys.executable, str(Path(__file__).resolve().parent / "check_no_requirejs.py"), str(root)],
                              capture_output=True, text=True)
        expect("no-requirejs passes on a declared mirror", done.returncode, 0)
        expect_says("and no-requirejs says why", done.stdout, "skip: mirror-walk is a read-only mirror")

    with tempfile.TemporaryDirectory(prefix="no-split-map-") as plain:
        code, text = run(check_splits, Path(plain))
        expect("splits passes on a consumer with no splits.json", code, 0)
        expect_says("and splits says it skipped", text, "skip: no splits.json, skipped")


def the_same_tree_under_another_origin_still_fails() -> None:
    """The control: the exemption is the declared origin, not the package name or the tree's shape."""
    holder, root = mirror_checkout("not-a-mirror", "git@github.com:Siteation/module-nebula-other.git")
    with holder:
        code, text = run(check_module_tests, root)
        expect("an undeclared untested module still fails the floor", code, 1)


def main() -> int:
    cases = (
        loader_layout_is_read,
        monorepo_with_code_is_read,
        self_registering_is_read,
        self_registering_untested_is_named,
        themes_are_not_modules,
        a_siteation_package_is_foreign_to_the_floor,
        a_siteation_root_is_foreign_to_the_floor,
        a_fully_qualified_registrar_is_read,
        a_vendored_test_does_not_satisfy_the_floor,
        an_unreadable_shape_fails_loudly,
        registration_answers_without_code_dir,
        registration_still_reads_a_loader,
        registration_reports_an_unregistered_module,
        the_crud_fixture_is_exempt_where_it_lives,
        a_vanished_crud_fixture_is_stale_in_its_owner,
        a_declared_mirror_is_outside_the_floor_and_the_manifest_gate,
        every_gate_that_drops_a_mirror_says_so,
        the_same_tree_under_another_origin_still_fails,
    )

    for check in cases:
        check()

    if failures:
        print("selftest_module_discovery FAILED:\n", file=sys.stderr)
        print("\n".join(failures), file=sys.stderr)
        return 1

    print(f"selftest_module_discovery: both checks answer as documented on {len(cases)} known trees.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
