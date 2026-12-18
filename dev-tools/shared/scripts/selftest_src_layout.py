#!/usr/bin/env python3
"""The gates read a monorepo that keeps its packages under `src/` the way they read `packages/`.

A repository says where its packages and admin theme live in `dev-tools/layout.json`, or the first
conventional directory holding package manifests answers. Known-answer cases for that resolution,
for the metapackage README table of such a repository (directory column first, `Ships in` marking
optional and development rows) and for a self-registering module written with a qualified class name.

Usage:  python3 scripts/selftest_src_layout.py
"""

from __future__ import annotations

import json
import subprocess
import sys
import tempfile
from pathlib import Path

SCRIPTS = Path(__file__).resolve().parent
sys.path.insert(0, str(SCRIPTS))

from nebula_packages import is_module_monorepo, packages_dir, theme_dir  # noqa: E402

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}\n      got:  {got!r}\n      want: {want!r}")


def write(path: Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text, encoding="utf-8")


def gate(script: str, tree: Path) -> tuple[int, str]:
    result = subprocess.run([sys.executable, str(SCRIPTS / script), str(tree)], capture_output=True, text=True)
    return result.returncode, result.stdout + result.stderr


def monorepo(where: Path, directory: str, readme_rows: str, require: list[str]) -> Path:
    for name in ("module-a", "module-b", "module-dev"):
        write(where / directory / name / "composer.json", json.dumps({"name": f"nebula/{name}"}))
        write(where / directory / name / "etc/module.xml", "<config/>")
    write(where / "composer.json", json.dumps({
        "name": "nebula/bundle", "type": "metapackage",
        "require": {"php": "^8.3", **{package: "^1.0" for package in require}},
    }))
    write(where / "README.md", "# Bundle\n\n| Directory | Composer package | Ships in |\n| --- | --- | --- |\n" + readme_rows)
    return where


def main() -> int:
    with tempfile.TemporaryDirectory() as temporary:
        work = Path(temporary)

        expect("src is found without any config", packages_dir(monorepo(work / "a", "src", "", [])), "src")
        expect("packages is found without any config", packages_dir(monorepo(work / "b", "packages", "", [])), "packages")
        expect("a repository with neither answers packages", packages_dir(work / "empty"), "packages")

        tree = monorepo(work / "c", "code-here", "", [])
        write(tree / "dev-tools/layout.json", json.dumps({"packages_dir": "code-here", "theme_dir": "code-here/theme"}))
        expect("layout.json names the packages directory", packages_dir(tree), "code-here")
        expect("layout.json names the theme directory", theme_dir(tree), "code-here/theme")
        expect("the theme defaults to the classic location", theme_dir(work / "a"), "design/adminhtml/Nebula/backend")
        expect("a src monorepo is a module monorepo", is_module_monorepo(work / "a"), True)

        rows = (
            "| `src/module-a` | `nebula/module-a` | nebula/bundle |\n"
            "| `src/module-b` | `nebula/module-b` | nebula/bundle |\n"
            "| `src/module-dev` | `nebula/module-dev` | development fixture |\n"
        )
        tree = monorepo(work / "readme-ok", "src", rows, ["nebula/module-a", "nebula/module-b"])
        code, out = gate("check_bundle_readme.py", tree)
        expect("a development row that is not required is accepted", code, 0)

        tree = monorepo(work / "readme-unlisted", "src", rows, ["nebula/module-a", "nebula/module-b", "nebula/extra"])
        code, out = gate("check_bundle_readme.py", tree)
        expect("a required package missing from the table fails", code, 1)
        expect("and names it", "nebula/extra" in out, True)

        tree = monorepo(work / "readme-unrequired", "src", rows, ["nebula/module-a"])
        code, out = gate("check_bundle_readme.py", tree)
        expect("a bundle row that is not required fails", code, 1)
        expect("and names it", "nebula/module-b" in out, True)

        tree = monorepo(work / "reg", "src", "", [])
        write(tree / "registration.php",
              "<?php\n\\Magento\\Framework\\Component\\ComponentRegistrar::register(\n"
              "    \\Magento\\Framework\\Component\\ComponentRegistrar::MODULE,\n    'Nebula_A',\n    __DIR__\n);\n")
        code, out = gate("check_registration.py", tree)
        expect("a self-registering module with qualified class names is read", code, 0)

    if failures:
        print(f"src layout selftest FAILED ({len(failures)} of {cases}):\n", file=sys.stderr)
        print("\n".join(f"  {f}" for f in failures), file=sys.stderr)
        return 1

    print(f"src layout selftest: {cases} case(s) agree with the layout resolution.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
