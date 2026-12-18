#!/usr/bin/env python3
"""Where a checkout lives does not change what any check looks at.

WHY THIS EXISTS

Nine call sites across nine checks skipped files by testing a substring against each file's
ABSOLUTE path, so a repository that merely lived under a directory named `vendor`, `Test`,
`tests`, `node_modules`, `dist`, `dev`, `dev-tools` or `.git` had every file beneath it skipped and
the check passed having looked at nothing. `check_version_policy` was fixed alone as #31; this
covers the rest, and this file is the known-answer half.

WHY THE FIXTURES ARE `Test/` AND `node_modules/`

Because `tests/` would have closed the class while leaving three checks carrying the defect. Each
check ships its own exclusion list, so which parent name blanks which check is not uniform.
Measured before writing this:

    under Test/          blanks 7 of 8      under .git/        blanks 5 of 8
    under node_modules/  blanks 7 of 8      under dist/        blanks 3 of 8
    under vendor/        blanks 7 of 8      under dev-tools/   blanks 2 of 8
    under tests/         blanks 5 of 8      under dev/         blanks 1 of 8

`check_xml_schemas`, `check_module_sequence` and `check_module_tests` carry no `/tests/` at all, so
a fixture built on the name the issue was written about cannot see them. `Test/` and
`node_modules/` between them reach every one.

WHAT EACH CASE ASSERTS

One fixture package holding files each check wants, plus files it should genuinely skip, planted
once under each pathological parent and once under a harmless one. Every check's own selection
function is then asked directly, and must return the same files in all three placements. Several of
those functions had to be extracted from loop bodies to be askable at all, which is its own
finding: the exclusions in `check_xml_schemas` and `check_module_tests` could not be questioned
before, because they existed only inside loops that need a Magento install to reach.

Usage:  python3 scripts/selftest_exclusions.py
Exit:   0 when placement is irrelevant to every check, 1 otherwise.
"""

from __future__ import annotations

import sys
import os
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402

import check_a11y  # noqa: E402
import check_dialog_display  # noqa: E402
import check_form_labels  # noqa: E402
import check_html_surgery  # noqa: E402
import check_mass_actions  # noqa: E402
import check_module_sequence  # noqa: E402
import check_module_tests  # noqa: E402
import check_utilities  # noqa: E402
import check_version_policy  # noqa: E402
import check_xml_schemas  # noqa: E402

failures: list[str] = []

# The parents that blank something, plus one that blanks nothing as the control.
PARENTS = ("Test", "node_modules", "vendor", "tests", "dist", "dev", "dev-tools", ".git", "harmless")

# A package holding, for each check, one file it must see and one it must skip.
FIXTURE = {
    "composer.json": '{"name": "q/root", "version": "1.0.0"}',
    "registration.php": "<?php\n",
    "code/Q/M/composer.json": '{"name": "q/m", "version": "1.0.0"}',
    "code/Q/M/etc/module.xml": "<config/>\n",
    "code/Q/M/Model/Thing.php": "<?php\nuse Magento\\Backend\\App\\Action;\n",
    "code/Q/M/Plugin/Bend.php": "<?php\n",
    "code/Q/M/view/adminhtml/templates/thing.phtml": "<div class='nebula-x'></div>\n",
    "code/Q/M/view/adminhtml/grid/thing.json": '{"massActions": []}',
    "code/Q/M/view/adminhtml/web/css/module.css": ".nebula-x { color: red }\n",
    # every one of these must be skipped, in every placement
    "vendor/acme/lib/composer.json": '{"name": "acme/lib", "version": "9.9.9"}',
    "vendor/acme/lib/x.php": "<?php\n",
    "vendor/acme/lib/x.phtml": "<div></div>\n",
    "node_modules/thing/x.phtml": "<div></div>\n",
    "code/Q/M/Test/Unit/ThingTest.php": "<?php\n",
    "code/Q/M/Test/Unit/_files/golden/bad.xml": "<not-a-schema/>\n",
}

# (label, what to call, what it should return, counted how)
def selections(package: Path) -> dict[str, list[Path]]:
    module = package / "code" / "Q" / "M"
    return {
        "a11y templates": check_a11y.templates_of(package),
        "a11y stylesheets": check_a11y.stylesheets_of(package),
        "dialog templates": check_dialog_display.templates_of(package),
        "html-surgery plugins": check_html_surgery.php_files(package),
        "xml-schemas files": check_xml_schemas.xml_files(package),
        "module-tests php": check_module_tests.shipped_php(module),
        "module-sequence dirs": check_module_sequence.module_dirs(package),
        "mass-actions definitions": check_mass_actions.definition_files(module),
        "utilities markup": list(check_utilities.markup_files(package)),
        "version-policy manifests": check_version_policy.manifests_of(package),
    }


def build(parent: str) -> Path:
    package = Path(tempfile.mkdtemp()) / parent / "estate" / "Repo"
    for relative, content in FIXTURE.items():
        path = package / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)
    return package


# ---------------------------------------------------------------------------
# the helper itself, on answers no check happens to exercise
#
# The last of these was found by mutation: replacing `parts[:-1]` with `parts`, so a file's own
# NAME counts as a directory, left both suites green. No check globs a file called `Test`, so
# nothing could tell. `directories_between` promises directory names, so the promise is asserted
# here rather than deleted for being unreachable from the checks.
# ---------------------------------------------------------------------------

HELPER_CASES: list[tuple[str, str, tuple[str, ...], bool]] = [
    ("a file beside the root", "x.phtml", ("vendor", "Test"), False),
    ("a file under an excluded directory", "vendor/a/x.phtml", ("vendor",), True),
    ("a file under a deeper excluded directory", "code/A/Test/Unit/x.php", ("Test",), True),
    ("a directory whose name merely starts the same", "vendors/a/x.php", ("vendor",), False),
    ("a multi-segment name, in order", "code/A/Test/Unit/_files/g.xml", ("Test/Unit/_files",), True),
    ("a multi-segment name, out of order", "code/A/Unit/Test/g.xml", ("Test/Unit",), False),
    ("a file NAMED like an excluded directory", "code/A/Test", ("Test",), False),
    ("a directory named like one, holding it", "code/A/Test/Test", ("Test",), True),
    ("an empty name matches nothing", "code/A/x.php", ("",), False),
]

helper_tree = Path("/tmp/nebula-selftest-tree")
for label, relative, names, expected in HELPER_CASES:
    got = is_inside(helper_tree / relative, helper_tree, names)
    if got != expected:
        failures.append(f"  is_inside, {label}: expected {expected}, got {got} for {relative!r}")


# The harmless placement is the oracle: whatever each check selects there is what it must select
# everywhere. Nothing is hardcoded, so the case cannot drift out of step with a check that
# legitimately changes what it collects.
control = build("harmless")
expected = {name: sorted(p.relative_to(control) for p in found)
            for name, found in selections(control).items()}

for name, found in expected.items():
    if not found:
        failures.append(f"  {name}: selected nothing even under harmless/, so the case proves nothing")

for parent in PARENTS:
    package = build(parent)
    for name, found in selections(package).items():
        got = sorted(p.relative_to(package) for p in found)
        if got != expected[name]:
            missing = [str(p) for p in expected[name] if p not in got]
            extra = [str(p) for p in got if p not in expected[name]]
            failures.append(
                f"  {name} under {parent}/: {len(got)} selected, expected {len(expected[name])}"
                + (f"; missing {missing[:3]}" if missing else "")
                + (f"; unexpected {extra[:3]}" if extra else "")
            )

# And the other direction, which a careless fix breaks: matching segments makes position 0
# reachable for the first time, so what lives INSIDE the tree must still be skipped.
for name, found in expected.items():
    inside = [p for p in found if p.parts[0] in ("vendor", "node_modules")
              or "Test" in p.parts]
    if inside:
        failures.append(f"  {name}: selected something it should skip: {[str(p) for p in inside][:3]}")


# ---------------------------------------------------------------------------
# who is BESIDE a checkout does not change what it sweeps (nebula-dev-tools#48)
# ---------------------------------------------------------------------------
#
# The other half of the same defect. The checks above skipped files by where the checkout sat;
# these swept repositories by who sat next to it. "Has a composer.json beside me" is not "is part
# of this estate", and under ~/Developer it reached a full Magento checkout and reported on
# Magento's own core test fixtures.
#
# Every case builds real git repositories, because the predicate reads `git remote get-url` and a
# fixture that cannot answer it would prove nothing about the rule.

import subprocess  # noqa: E402
from nebula_packages import estate_trees, excluded_note, is_estate_checkout  # noqa: E402

GIT_ENV = {**os.environ, "GIT_CONFIG_GLOBAL": "/dev/null", "GIT_CONFIG_SYSTEM": "/dev/null"}


def repo(at: Path, origin: str | None) -> Path:
    """A directory that is a package, and a git repository when given an origin."""
    at.mkdir(parents=True, exist_ok=True)
    (at / "composer.json").write_text('{"name": "x/y"}')
    if origin is not None:
        subprocess.run(["git", "init", "-q"], cwd=at, env=GIT_ENV, check=True, capture_output=True)
        subprocess.run(["git", "remote", "add", "origin", origin], cwd=at, env=GIT_ENV,
                       check=True, capture_output=True)
    return at


try:
    subprocess.run(["git", "--version"], check=True, capture_output=True, timeout=10)
except (OSError, subprocess.SubprocessError):
    print("estate-membership cases SKIPPED: no git on this machine", file=sys.stderr)
else:
    estate = Path(tempfile.mkdtemp()) / "estate"
    root = repo(estate / "nebula-dev-tools", "git@github.com:Nebula-Suite/nebula-dev-tools.git")
    repo(estate / "nebula-admin-laneb", "git@github.com:Siteation/Nebula-Admin.git")
    repo(estate / "over-https", "https://github.com/Siteation/nebula-frontend.git")
    repo(estate / "hyva-commerce", None)                                  # an install: no remote
    repo(estate / "mage-tiller", "git@github.com:other-org/other-repo.git")  # someone else's org
    foreign = repo(estate / "magento2-seed", "git@github.com:Siteation/magento2-seed.git")
    (foreign / "composer.json").write_text('{"name": "siteation/magento2-seed"}')
    (estate / "no-manifest").mkdir()                                      # not a package at all

    kept, excluded = estate_trees(root)
    names = sorted(p.name for p in kept)

    expect_m = lambda n, a, b: failures.append(f"  {n}: expected {b!r}, got {a!r}") if a != b else None

    expect_m("the estate siblings are swept", names,
             ["nebula-admin-laneb", "nebula-dev-tools", "over-https"])
    expect_m("a siteation/ package is foreign and not swept", "magento2-seed" in names, False)
    expect_m("and is named as skipped with its reason",
             any("magento2-seed" in e and "siteation/" in e for e in excluded), True)
    expect_m("an install with no remote is not swept", "hyva-commerce" in names, False)
    expect_m("another org's repository is not swept", "mage-tiller" in names, False)
    expect_m("a directory with no manifest is not offered", "no-manifest" in names, False)

    # THE PIN. Before this change the rule was `(d / "composer.json").is_file()`, and under it
    # every one of these is swept. The exclusion is only real if it removes something.
    old_rule = sorted(d.name for d in estate.iterdir()
                      if d.is_dir() and (d / "composer.json").is_file())
    expect_m("the old rule swept the strangers too", old_rule,
             ["hyva-commerce", "mage-tiller", "magento2-seed", "nebula-admin-laneb", "nebula-dev-tools",
              "over-https"])
    expect_m("and this change removes exactly the strangers",
             sorted(set(old_rule) - set(names)), ["hyva-commerce", "mage-tiller", "magento2-seed"])

    note = excluded_note(excluded) or ""
    expect_m("the skipped are named", "hyva-commerce" in note and "mage-tiller" in note, True)
    expect_m("and the reason is given", "no git origin" in note and "other-org" in note, True)
    expect_m("nothing skipped says so rather than staying silent",
             excluded_note([]), None)

    # The root is never tested against the predicate: you are standing in it and asked it to check
    # itself. A fresh clone with no remote, or a fork, would otherwise drop itself from its own
    # sweep and pass having read nothing. Caught by the version-policy selftest, whose fixtures are
    # plain directories rather than repositories.
    lonely = repo(Path(tempfile.mkdtemp()) / "solo" / "repo", None)
    kept_alone, _ = estate_trees(lonely)
    expect_m("a remote-less root still sweeps itself", [p.name for p in kept_alone], ["repo"])
    expect_m("but it is not an estate checkout by the predicate", is_estate_checkout(lonely), False)


if failures:
    print("exclusion selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print(f"exclusion selftest: {len(expected)} check(s) x {len(PARENTS)} placement(s) "
      f"= {len(expected) * len(PARENTS)} case(s), plus {len(HELPER_CASES)} on the helper "
      f"and 14 on estate membership; neither placement nor neighbours change what is swept.")
sys.exit(0)
