#!/usr/bin/env python3
"""`css-classes` and `test-deps` read a repository whose packages ARE the modules.

WHY THIS EXISTS

nebula-storefront keeps its modules at `packages/<name>/` with `etc/`, `view/`, `Test/Unit/` directly
inside, and no `code/<Vendor>/<Module>/` anywhere. Two gates assumed the other layout and answered
without looking (nebula-dev-tools#77):

  * `css-classes` declared the admin theme's stylesheet roots and templates under `code/`. Run at
    nebula-storefront's root it found no stylesheet and refused, and the five templates there that use
    `nebula-*` classes were checked by nothing.
  * `test-deps` globbed `code/*/*/Test/Unit`. nebula-storefront holds 164 unit test files under
    `packages/*/Test/Unit`; the gate read none of them and printed a pass over "0 test file(s)".

A gate that reads nothing and passes is the worst answer it can give, so every case here is a tree
built with its answer known, the directions are asserted to FAIL as well as pass, and the files-read
count in the output is asserted, because that number is what showed the vacuous pass.

Usage:  python3 scripts/selftest_repo_layout.py
Exit:   0 when both gates read the packages layout, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import subprocess
import sys
import tempfile
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
SCRIPTS = REPO / "scripts"
RUNNER = REPO / "bin" / "nebula-gates"
ANSI = re.compile(r"\033\[[0-9;]*m")

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}\n      got:  {got!r}\n      want: {want!r}")


def write(path: Path, text: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text)


def frontend(where: Path, *, baseline: str = "", modules: list[str] | None = None) -> Path:
    """A nebula-frontend-shaped repository: one module package, one template, one test."""
    write(where / "composer.json", json.dumps({"name": "siteation/fixture"}))
    package = where / "packages" / "magento2-probe"
    write(package / "composer.json", json.dumps({"name": "siteation/magento2-probe"}))
    write(package / "etc" / "module.xml",
          '<?xml version="1.0"?><config><module name="Siteation_Probe"/></config>\n')
    write(package / "view" / "frontend" / "templates" / "probe.phtml",
          '<div class="nebula-defined nebula-undefined"></div>\n')
    write(package / "view" / "frontend" / "web" / "css" / "probe.css", ".nebula-defined { color: red; }\n")
    write(package / "Test" / "Unit" / "ProbeTest.php",
          "<?php\nuse Magento\\Catalog\\Model\\Product;\nuse Magento\\Framework\\Phrase;\n")
    write(where / "dev-tools" / "css-classes-baseline.txt", baseline)
    write(where / "dev-tools" / "magento-test-deps.json",
          json.dumps({"modules": modules or [], "not_packages": {}}))
    return where


def gate(script: str, tree: Path) -> tuple[int, str]:
    result = subprocess.run([sys.executable, str(SCRIPTS / script), str(tree)],
                            capture_output=True, text=True)
    return result.returncode, result.stdout + result.stderr


def runner(tree: Path, *names: str) -> tuple[int, dict[str, str]]:
    """The runner's row per gate, keyed by gate name, so a SKIP cannot pass for a PASS."""
    result = subprocess.run([sys.executable, str(RUNNER), *names], cwd=tree,
                            capture_output=True, text=True)
    rows: dict[str, str] = {}
    for line in ANSI.sub("", result.stdout).splitlines():
        parts = line.split(None, 2)
        if len(parts) >= 2 and parts[1] in names:
            rows[parts[1]] = f"{parts[0]} {parts[2] if len(parts) > 2 else ''}".strip()
    return result.returncode, rows


def main() -> int:
    with tempfile.TemporaryDirectory() as temporary:
        work = Path(temporary)

        tree = frontend(work / "undefined-class")
        code, out = gate("check_css_classes.py", tree)
        expect("css-classes fails on a class no stylesheet in the packages defines", code, 1)
        expect("and names the class", ".nebula-undefined" in out, True)
        expect("and names the template by its path in the repository",
               "packages/magento2-probe/view/frontend/templates/probe.phtml" in out, True)
        expect("and does not call the defined class undefined", ".nebula-defined\n" in out, False)

        tree = frontend(work / "baselined", baseline="nebula-undefined\n")
        code, out = gate("check_css_classes.py", tree)
        expect("css-classes passes once the class is baselined", code, 0)
        expect("and reports reading 1 template and 1 stylesheet",
               "1 template(s), 1 stylesheet(s) read" in out, True)

        tree = frontend(work / "stale", baseline="nebula-undefined\nnebula-gone\n")
        code, out = gate("check_css_classes.py", tree)
        expect("css-classes calls a baseline line for a class nobody uses stale", code, 1)
        expect("and names it", "nebula-gone" in out, True)

        tree = frontend(work / "undeclared")
        code, out = gate("check_test_magento_deps.py", tree)
        expect("test-deps fails on a namespace the packages' tests use and nobody declared", code, 1)
        expect("and names it", "Magento\\Catalog" in out, True)

        tree = frontend(work / "declared", modules=["Magento\\Catalog"])
        code, out = gate("check_test_magento_deps.py", tree)
        expect("test-deps passes once it is declared", code, 0)
        expect("and reports reading 1 test file, not 0", "1 test file(s) reference" in out, True)

        tree = frontend(work / "stale-declaration", modules=["Magento\\Catalog", "Magento\\Sales"])
        code, out = gate("check_test_magento_deps.py", tree)
        expect("test-deps calls a declaration no test references dead", code, 1)
        expect("and names it", "Magento\\Sales" in out, True)

        tree = frontend(work / "run-css", baseline="nebula-undefined\n")
        code, rows = runner(tree, "css-classes")
        expect("the runner answers css-classes here instead of skipping it",
               rows.get("css-classes", "").split()[0] if rows.get("css-classes") else "(no row)", "PASS")

        tree = frontend(work / "run-deps", modules=["Magento\\Catalog"])
        code, rows = runner(tree, "test-deps")
        expect("the runner answers test-deps here instead of skipping it",
               rows.get("test-deps", "").split()[0] if rows.get("test-deps") else "(no row)", "PASS")

        tree = frontend(work / "run-fail")
        code, rows = runner(tree, "test-deps", "css-classes")
        expect("and fails the run when either gate finds something", code, 1)

    if failures:
        print(f"repo layout selftest FAILED ({len(failures)} of {cases}):\n", file=sys.stderr)
        print("\n".join(f"  {f}" for f in failures), file=sys.stderr)
        return 1

    print(f"repo layout selftest: {cases} case(s); both gates read a packages-as-modules repository.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
