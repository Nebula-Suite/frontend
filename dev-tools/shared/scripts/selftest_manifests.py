#!/usr/bin/env python3
"""The manifest gate answers correctly on trees whose answer is known.

WHY THIS EXISTS

`check_composer_manifests.py` reported for weeks that `qoliber/nebula-frontend` renders admin
markup and must require the admin theme. The user settled it: that package is storefront only,
and the detection was wrong. The trigger was one file in a TEST FIXTURE —
`dev/fixtures/Acme_ComponentSourceProbe/view/adminhtml/component/probe.json`, a fake module a
scanner test walks, rooted by a `registration.php` with no composer.json — which the
nested-package boundary did not own because it only knew composer.json as a boundary marker
(nebula-frontend#147 item 2, fixed as this repository's own issue).

Nothing caught that, because nothing ever asked `renders_admin_markup()` a question whose answer
was known in advance. This is the same lesson `selftest_a11y.py` records about the a11y
detectors, applied to the gate that found everyone else's manifest violations.

WHAT IT ASSERTS

Small package trees, one per behaviour the gate claims, in BOTH directions. The pin for the
false positive above reproduces the triggering input file for file, so the fix is held by the
input that broke it rather than by a pattern nudged until one repository went quiet. The
positive cases matter as much: a boundary rule widened too far would excuse a real package's
own admin markup, report nothing, and look like success.

The waiver contract (`extra.nebula-manifest-exceptions`) is asserted the same way: a stated
reason waives and still prints, a blank reason is a violation, an unknown rule is a violation,
an unmarked divergence still fails, and a waiver whose finding does not occur is STALE and
fails. The negative cases are the marker's whole design, since a waiver that can fail silently
is the hole the gate exists to close, and a stale one that sits quietly is the same hole aging.

Fixtures rather than real repositories on purpose. A real tree pinned here would fail the day
someone improves it, which trains people to edit the expectation.

Usage:  python3 scripts/selftest_manifests.py
Exit:   0 when the gate answers as documented, 1 otherwise.
"""

from __future__ import annotations

import json
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import check_composer_manifests as gate  # noqa: E402


def build(root: Path, files: dict[str, str]) -> None:
    for relative, content in files.items():
        path = root / relative
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)


failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


# ---------------------------------------------------------------------------
# renders_admin_markup: the boundary question
# ---------------------------------------------------------------------------

MARKUP_CASES: list[tuple[str, dict[str, str], bool]] = [
    (
        # THE PIN, nebula-frontend#147 item 2: the exact input that made a storefront-only
        # repository "render admin markup". A Magento component root (registration.php,
        # no composer.json) nested as a test fixture. Red on the old boundary, green now.
        "a fixture module rooted by registration.php alone",
        {
            "composer.json": "{}",
            "dev/fixtures/Acme_ComponentSourceProbe/registration.php": "<?php\n",
            "dev/fixtures/Acme_ComponentSourceProbe/etc/module.xml": "<config/>\n",
            "dev/fixtures/Acme_ComponentSourceProbe/view/adminhtml/component/probe.json":
                '{"label": "Probe"}\n',
        },
        False,
    ),
    (
        # The other direction, and the over-fix guard: a real module's own markup sits
        # beside its own registration.php at the package ROOT, and the root is never
        # nested in itself, so the new boundary must not excuse it.
        "a package's own admin layout beside its own registration.php",
        {
            "composer.json": "{}",
            "registration.php": "<?php\n",
            "view/adminhtml/layout/default.xml": "<page/>\n",
        },
        True,
    ),
    (
        "markup owned by a nested composer package",
        {
            "composer.json": "{}",
            "packages/inner/composer.json": "{}",
            "packages/inner/view/adminhtml/layout/default.xml": "<page/>\n",
        },
        False,
    ),
    (
        "static assets under view/adminhtml/web only",
        {
            "composer.json": "{}",
            "view/adminhtml/web/images/preview.json": "{}\n",
        },
        False,
    ),
    (
        "storefront markup only",
        {
            "composer.json": "{}",
            "view/frontend/templates/hero.phtml": "<div></div>\n",
        },
        False,
    ),
]

for name, files, expected in MARKUP_CASES:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp) / "pkg"
        build(root, files)
        expect(name, gate.renders_admin_markup(root), expected)


# ---------------------------------------------------------------------------
# the waiver contract, through check_constraints
# ---------------------------------------------------------------------------

DIVERGENT = {"require": {"magento/framework": ">=103.0.5 <104"}}


def constraint_run(manifest: dict) -> tuple[list[str], list[str]]:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp) / "pkg"
        build(root, {"composer.json": json.dumps(manifest)})
        problems: list[str] = []
        waived: list[str] = []
        gate.check_constraints(root, problems, waived)
        return problems, waived


problems, waived = constraint_run(DIVERGENT)
expect("an unmarked divergence still fails", len(problems), 1)
expect("an unmarked divergence is not waived", waived, [])

problems, waived = constraint_run(
    DIVERGENT
    | {"extra": {gate.WAIVER_KEY: {"constraint:magento/framework": "runs on stores we do not ship to"}}}
)
expect("a waived divergence does not fail", problems, [])
expect("a waived divergence still prints", len(waived), 1)
if waived and "runs on stores we do not ship to" not in waived[0]:
    failures.append(f"  the waived line carries the reason: got {waived[0]!r}")

problems, waived = constraint_run(
    DIVERGENT | {"extra": {gate.WAIVER_KEY: {"constraint:magento/framework": "   "}}}
)
expect("a blank reason is a violation and does not waive", len(problems), 2)
expect("a blank reason waives nothing", waived, [])

problems, waived = constraint_run(
    DIVERGENT | {"extra": {gate.WAIVER_KEY: {"constraint:magento/frame": "typo"}}}
)
expect("an unknown rule is a violation and does not waive", len(problems), 2)
expect("an unknown rule waives nothing", waived, [])

problems, waived = constraint_run(
    {"require": {"magento/framework": "~103.0.9"}, "extra": {gate.WAIVER_KEY: "why"}}
)
expect("a non-object marker is a violation", len(problems), 1)

problems, waived = constraint_run(
    {
        "require": {"magento/framework": "~103.0.9"},
        "extra": {gate.WAIVER_KEY: {"constraint:magento/framework": "kept for old times"}},
    }
)
expect("a waiver whose constraint agrees is stale and fails", len(problems), 1)
if problems and "stale" not in problems[0]:
    failures.append(f"  the stale line says stale: got {problems[0]!r}")
expect("a stale waiver waives nothing", waived, [])

problems, waived = constraint_run(
    {"extra": {gate.WAIVER_KEY: {"constraint:magento/framework": "package not even required"}}}
)
expect("a waiver without the requirement is stale and fails", len(problems), 1)

# The PHP range is one exact list across the estate, matching Magento 2.4.9's own; `^8.3` would
# also admit a PHP 8.6 nothing has been tested on.
problems, waived = constraint_run({"require": {"php": "~8.3.0 || ~8.4.0 || ~8.5.0"}})
expect("the estate's PHP range passes", problems, [])
problems, waived = constraint_run({"require": {"php": "^8.3"}})
expect("an open-ended ^8.3 fails", len(problems), 1)

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "pkg"
    build(
        root,
        {
            "composer.json": "{}",
            "packages/inner/composer.json": json.dumps(
                {"extra": {gate.WAIVER_KEY: {"admin-markup": "cannot apply here"}}}
            ),
        },
    )
    problems = []
    waived = []
    gate.check_constraints(root, problems, waived)
    expect("an admin-markup waiver on a nested manifest is stale", len(problems), 1)


# ---------------------------------------------------------------------------
# the admin-markup waiver, through check(), which is where its line is written
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "pkg"
    build(
        root,
        {
            "composer.json": json.dumps(
                {
                    "name": "qoliber/selftest-admin-waiver",
                    "description": "selftest fixture",
                    "type": "magento2-module",
                    "license": "proprietary",
                    "extra": {gate.WAIVER_KEY: {"admin-markup": "a stated, argued reason"}},
                }
            ),
            "registration.php": "<?php\n",
            "view/adminhtml/layout/default.xml": "<page/>\n",
        },
    )
    problems = []
    waived = []
    gate.check(root, problems, waived)
    expect("a waived admin-markup finding does not fail", problems, [])
    expect("a waived admin-markup finding still prints", len(waived), 1)

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "pkg"
    build(
        root,
        {
            "composer.json": json.dumps(
                {
                    "name": "qoliber/selftest-stale-waiver",
                    "description": "selftest fixture",
                    "type": "magento2-module",
                    "license": "proprietary",
                    "extra": {gate.WAIVER_KEY: {"admin-markup": "renders nothing any more"}},
                }
            ),
            "registration.php": "<?php\n",
        },
    )
    problems = []
    waived = []
    gate.check(root, problems, waived)
    expect("an admin-markup waiver with no markup is stale and fails", len(problems), 1)
    expect("a stale admin-markup waiver waives nothing", waived, [])


# ---------------------------------------------------------------------------
# which package the admin-markup rule asks for (#60)
# ---------------------------------------------------------------------------


def markup_run(requires: dict[str, str], name: str = "qoliber/selftest-admin-renderer",
               admin_requires: frozenset[str] = frozenset()) -> list[str]:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp) / "pkg"
        build(
            root,
            {
                "composer.json": json.dumps(
                    {
                        "name": name,
                        "description": "selftest fixture",
                        "type": "magento2-module",
                        "license": "proprietary",
                        "require": requires,
                    }
                ),
                "registration.php": "<?php\n",
                "view/adminhtml/layout/default.xml": "<page/>\n",
            },
        )
        problems: list[str] = []
        gate.check(root, problems, [], admin_requires)
        return problems


expect("rendering admin markup and requiring nebula/admin passes", markup_run({"nebula/admin": "^1.0"}), [])
# `nebula/admin` replaces the old name, but a replace only answers for a package something else
# installs. Requiring the old name alone installs nothing that renders.
expect("requiring only the replaced nebula/admin-theme still fails",
       len(markup_run({"nebula/admin-theme": "^1.0"})), 1)
missing = markup_run({})
expect("requiring nothing fails", len(missing), 1)
if missing and "nebula/admin" not in missing[0]:
    failures.append(f"  the missing-require line names nebula/admin: got {missing[0]!r}")

# nebula/admin requires nebula/module-ui-bridge, so the reverse require would be circular
# (nebula-dev-tools#64 item 1). The exemption follows the admin's own manifest.
ADMIN_DEPENDS_ON = frozenset({"nebula/module-ui-bridge"})
expect("a package the admin requires needs no admin require",
       markup_run({}, "nebula/module-ui-bridge", ADMIN_DEPENDS_ON), [])
expect("an admin-markup package the admin does not require still fails",
       len(markup_run({}, "qoliber/selftest-admin-renderer", ADMIN_DEPENDS_ON)), 1)
expect("without the admin's manifest nothing is exempt",
       len(markup_run({}, "nebula/module-ui-bridge")), 1)


def dependencies_run(manifests: dict[str, dict]) -> frozenset[str]:
    with tempfile.TemporaryDirectory() as tmp:
        trees = []
        for directory, manifest in manifests.items():
            build(Path(tmp) / directory, {"composer.json": json.dumps(manifest)})
            trees.append(Path(tmp) / directory)
        return gate.admin_dependencies(trees)


expect("the admin's requires are read from its sibling manifest",
       dependencies_run({
           "Nebula-Admin": {"name": "nebula/admin",
                            "require": {"php": "~8.3.0", "nebula/module-ui-bridge": "^1.0"}},
           "other": {"name": "qoliber/other", "require": {"qoliber/not-the-admins": "^1.0"}},
       }), frozenset({"php", "nebula/module-ui-bridge"}))
expect("no admin among the trees exempts nothing",
       dependencies_run({"other": {"name": "qoliber/other", "require": {"x/y": "^1"}}}), frozenset())

GOOD = {"require": {"php": "~8.3.0 || ~8.4.0 || ~8.5.0", "magento/framework": "~103.0.9"}}


def vendor_problems(name: str) -> list[str]:
    return [p for p in constraint_run({"name": name} | GOOD)[0] if "is named" in p]


expect("a siteation/ package is skipped by the vendor rule", vendor_problems("siteation/magento2-seed"), [])
expect("any siteation/ package is skipped, listed or not", vendor_problems("siteation/magento2-other"), [])
expect("a siteation/ package is not held to the constraint contract",
       constraint_run({"name": "siteation/magento2-other"} | DIVERGENT)[0], [])
expect("a non-siteation name still fails the vendor rule", len(vendor_problems("acme/thing")), 1)
expect("requiring a siteation/ package is never a finding",
       [p for p in constraint_run(
           {"name": "nebula/selftest-consumer", "require": GOOD["require"]
            | {"siteation/magento2-unlisted": "^1.0"}})[0] if "siteation" in p], [])


if failures:
    print("manifest selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

count = len(MARKUP_CASES) + 9 + 4 + 3 + 5 + 5
print(f"manifest selftest: {count} known-answer case(s) agree with the gate.")
sys.exit(0)
