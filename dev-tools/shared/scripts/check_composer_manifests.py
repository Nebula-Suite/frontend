#!/usr/bin/env python3
"""Validate the Composer manifest of this package and of every sibling beside it.

No gate read a composer.json until 2026-08-05, and three of the nine Nebula
packages had metadata that prevents installation: a requirement on a package
that does not exist, an unsatisfiable version constraint, and a missing
`license` field on a package about to be sold. None of those is visible to
phpcs, phpstan, phpunit, tsc, vitest or nebula:lint, because none of them reads
the file that decides whether the package can be installed at all.

Sibling discovery mirrors the `pro` phpunit suite: Nebula Pro packages are
separate repositories that sit beside this one under package-source/siteation/.
A bare CI checkout has no siblings, so the sibling half is simply empty there
and the root check still runs, exactly as the `pro` suite behaves. The run SAYS
so now: three violations sat on `main` while every repository's CI stayed green,
because a run that had nothing to compare across repositories looked identical
to one that compared and found nothing (nebula-dev-tools#1). The exit code is
unchanged — a checkout with no siblings is not failing — but the last line names
what went unchecked.

`--no-check-all` drops the publish-to-Packagist best-practice warnings (these
are magento2-component packages, not Packagist libraries). `--no-check-version`
drops the "version field is present" warning: that field is deliberate, because
these packages are installed through Composer PATH repositories where the field
is what the parent install resolves against. `--strict` then fails on anything
left, which is an actually malformed manifest.

Beyond `composer validate`, two Nebula-specific contracts are checked, both of
which validate cleanly today and neither of which any tool would catch:

  * every package declares a `license`. Composer treats a missing license as
    "unlicensed", which for a paid bundle member is the wrong answer in the one
    place a buyer's legal team looks.
  * every package that RENDERS ADMIN MARKUP requires `nebula/admin`.
    There is no Pro admin theme: a Pro module renders inside the free one,
    against its design tokens and its component vocabulary, so a package that
    renders without depending on it can be installed where it cannot render.

    The rule is structural rather than a list, and that matters. A package with
    no admin templates, no definitions and no admin layout renders nothing there
    and owes the theme nothing: `module-nebula-ai-translate` is a translation
    engine behind a controller, and `qoliber/nebula-pro` is a metapackage that is
    not code at all. Both used to need a hand-maintained exemption; now they
    simply render no admin markup, and if either ever grows a template the
    requirement applies to it automatically. A hand-maintained list of exceptions
    is a list that rots.

    Corrected 2026-08-13, when the check went red on a package that was doing
    nothing wrong. It asked "does this ship a view layer" and walked every `view`
    directory it could reach, which produced two false positives at once on
    `qoliber/nebula-frontend`: the walk descended into that repo's own
    `vendor/` and read Magento's admin templates out of a dependency, and the
    question ignored the area, so a storefront theme counted as rendering in the
    admin. Both are fixed in `renders_admin_markup()` below, and both stay
    structural — the fix narrows the question, it does not add an exception.

A third contract was added on 2026-08-13: THE CONSTRAINT SET.

  * where a manifest declares `php`, it declares `~8.3.0 || ~8.4.0 || ~8.5.0`.
  * where it declares `magento/framework`, it declares `~103.0.9`.

    This is the contract the estate had already broken in every direction at
    once, silently, because no gate read it. Twenty-eight admin manifests said
    `^8.2` and eight Pro ones said `^8.1`, both of which are unreachable —
    magento/framework 103.0.9 requires ~8.3.0||~8.4.0||~8.5.0, so a merchant on
    8.2 cannot install Magento 2.4.9 and can never reach the package. Two
    storefront manifests said `>=8.1.0`, which is worse than wrong: it has no
    upper bound, so Composer will happily resolve PHP 9.0 the day it exists.
    Six said `~8.4.0`, which locked out an 8.3 that nothing had shown failing.
    And `qoliber/nebula-menu-manager` said `magento/framework: "*"`.

    Every one of those validated cleanly. That is the point of this contract:
    Composer has no opinion about whether a constraint is *reachable*, only
    about whether it parses, so the drift was invisible to `composer validate`,
    to phpstan, and to every other gate in the estate.

    THE SCOPE IS WIDER THAN THE OTHER TWO CONTRACTS, deliberately. The licence
    and theme rules apply to whole packages, so they run on the root and its
    siblings — thirteen. The constraint rule runs on every manifest in every one
    of those trees, because that is where the drift actually lived: the admin's
    twenty-six per-module manifests and the storefront's eight package manifests
    are exactly the files nothing was reading. Nesting is what hid them.

    `phpVersion: 80300` in the PHPStan configs is the other half of this and the
    two are meant to agree — this one checks what the manifests promise, that
    one checks what the code does. Move the floor and both change together.

A manifest can WAIVE a named rule it diverges from on purpose, with a stated
reason, and the divergence prints as waived on every run instead of failing —
see `WAIVER_KEY` below for the shape and for why silent opt-outs are the one
thing this marker must never become.

Usage:  python3 scripts/check_composer_manifests.py [package-root]
Exit:   0 every manifest valid or waived-with-reason, 1 otherwise.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import FOREIGN_VENDOR, estate_trees, is_foreign_package, is_read_only_mirror, mirror_skip_note  # noqa: E402  (needs this directory on the path first)

VALIDATE = [
    "composer",
    "validate",
    "--no-check-all",
    "--no-check-version",
    "--no-check-lock",
    "--strict",
]

# Only the name itself. `nebula/admin` replaces `nebula/admin-theme`, but a replace answers only for
# a package something else installs, so requiring the old name alone would install nothing that renders.
FREE_THEME = "nebula/admin"

# The constraint contract. One PHP range and one framework constraint across the
# estate. The framework constraint was chosen on 2026-08-13, the PHP range on 2026-09-26:
#
#   php               ~8.3.0 || ~8.4.0 || ~8.5.0
#                               exactly the framework's own supported set, so no
#                               manifest promises a PHP minor Magento does not run on.
#   magento/framework ~103.0.9  the version Magento 2.4.9 ships, which is the only
#                               version anything in the estate is verified against.
#                               Still admits a future 2.4.10 on the 103.0.x line.
#
# Changing either of these is a product decision, not a tidy-up. If one moves,
# it moves here, in the manifests, and in `phpVersion` in the PHPStan configs,
# together — the whole reason this contract exists is that those three drifted.
REQUIRED_CONSTRAINTS = {
    "php": "~8.3.0 || ~8.4.0 || ~8.5.0",
    "magento/framework": "~103.0.9",
}

# The vendor contract, taken on 2026-08-18 and widened on 2026-09-21. The repositories stay on the
# `Siteation` GitHub org, which is a different thing and unaffected — `qoliber/module-nebula` has
# shipped from `Siteation/module-nebula` since the splits began.
#
# TWO VENDORS, DELIBERATELY, AND NOT FOREVER. The estate is mid-migration from `qoliber/` to
# `nebula/`: the admin's free modules moved first, the storefront stack followed on 2026-09-21, and
# the admin Pro packages have not moved yet. Accepting both is what lets the gate keep firing on a
# THIRD vendor during the window; narrowing it to `nebula/` early would fail every unmigrated Pro
# manifest, and the usual answer to a gate that fails on correct code is to switch the gate off.
# Drop `qoliber/` when the last Pro package is renamed — the entry is the reminder.
#
# It is a gate rather than a convention because the estate has spent two renames proving how
# quietly a vendor prefix drifts: thirteen manifests had kept `siteation/` names through two
# repository renames and a monorepo cutover, and nothing in the estate could say so.
SHIPPED_VENDORS = ("nebula/", "qoliber/")

# The CRUD generator's golden fixtures ship a manifest named `vendor/module-module`, because that
# is what a generated module's manifest looks like before a human names it. The constraint contract
# above applies to them on purpose — an unreachable PHP floor in generated output is a real defect —
# but a placeholder vendor is not a rename anyone forgot.
PLACEHOLDER_VENDOR = "vendor/"


# THE DELIBERATE-EXCEPTION MARKER, added 2026-09-11. The contracts above are estate defaults,
# and one package has now diverged from one on purpose: `qoliber/magento2-frontend-compat-report`
# keeps `magento/framework >=103.0.5 <104` because its whole job is to run on stores that carry
# none of our software, often on versions the estate has dropped (its issue #2, decided by the
# user). A gate that flags a deliberate, documented divergence on every run trains people to
# ignore it, and it spends the credibility of the checks standing beside it.
#
# So a manifest may waive a named rule — under three conditions that keep the waiver from
# becoming the silent hole this gate exists to close:
#
#   * it lives in the diverging manifest itself, under `extra.nebula-manifest-exceptions`,
#     keyed by rule, valued by a stated REASON. A blank reason is a violation: "we meant to"
#     is not a reason, and the reason is what the next reader weighs against deleting the field.
#   * the gate still PRINTS the waived finding, with its reason, on every run. Waived is a
#     third state beside pass and fail, never an absence.
#   * only rules named below can be waived, so a typo waives nothing silently and a rule
#     nobody has argued for cannot be opted out of. The licence and vendor contracts are
#     deliberately not here: no package has made the case, and this set should only grow
#     with one.
#   * a waiver whose finding does not occur is STALE, and stale FAILS the run. Left in
#     place it is dead configuration nobody can tell from a load-bearing one — the same
#     silence-reads-as-pass disease the sibling notice cured. Failing is safe precisely
#     because a stale waiver masks nothing: the moment its finding returns, the waiver is
#     load-bearing again and stops being stale.
#
# Rule ids: `constraint:<package>` for a REQUIRED_CONSTRAINTS divergence in the manifest that
# carries the marker; `admin-markup` for the admin-theme requirement on the package whose root
# manifest carries it.
WAIVER_KEY = "nebula-manifest-exceptions"

WAIVABLE_RULES = {"admin-markup"} | {f"constraint:{package}" for package in REQUIRED_CONSTRAINTS}


def waivers_of(manifest: dict, source: str, problems: list[str]) -> dict[str, str]:
    """The valid waivers a manifest declares. Malformed ones are violations, not waivers."""
    declared = manifest.get("extra", {}).get(WAIVER_KEY, {})
    if not isinstance(declared, dict):
        problems.append(
            f"  {source}: `extra.{WAIVER_KEY}` must be an object of rule: reason, "
            f"got {type(declared).__name__}."
        )
        return {}
    waivers: dict[str, str] = {}
    for rule, reason in sorted(declared.items()):
        if rule not in WAIVABLE_RULES:
            problems.append(
                f"  {source}: waives {rule!r}, which is not a rule this gate lets a manifest "
                f"waive ({', '.join(sorted(WAIVABLE_RULES))}). A typo here would otherwise "
                f"waive nothing, silently."
            )
        elif not isinstance(reason, str) or not reason.strip():
            problems.append(
                f"  {source}: waives {rule!r} without a reason. The reason is the waiver: it "
                f"is what the next reader weighs before deleting the divergence as tidying."
            )
        else:
            waivers[rule] = reason.strip()
    return waivers


def manifest_of(directory: Path) -> dict | None:
    path = directory / "composer.json"
    if not path.is_file():
        return None
    try:
        return json.loads(path.read_text())
    except json.JSONDecodeError as exc:
        return {"__parse_error__": str(exc)}


# Directories the walk must never descend into. `vendor` and `node_modules` are
# not this package's code: a sibling that carries its own dev harness would
# otherwise contribute Magento's own admin view layer and be judged on it.
SKIP_DIRS = {".git", "vendor", "node_modules", "dev-tools"}


def owned_by_a_nested_package(path: Path, root: Path) -> bool:
    """True when `path` sits inside a package nested in `root` rather than in `root` itself.

    A repository can contain other packages — `packages/<name>/composer.json` in the two
    monorepos, `code/Vendor/Module/composer.json` in the admin. Their files belong to them, and
    asking a question about the outer manifest by reading the inner package's files gives the
    outer one credit, or blame, for something it does not ship.

    `registration.php` marks a package boundary too, since 2026-09-11. It is Magento's own
    component root, and a component nested there without a composer.json of its own is one
    Composer cannot install and the outer manifest does not autoload — a test fixture. The
    concrete case: `qoliber/nebula-frontend` carries `dev/fixtures/Acme_ComponentSourceProbe/`,
    a fake module a scanner test walks, whose `view/adminhtml/component/probe.json` made the
    storefront-only root "render admin markup" (nebula-frontend#147 item 2). The boundary stays
    structural rather than a skip list: a real package's own markup sits beside its own
    registration.php at its ROOT, and the root is never nested in itself, so nothing a package
    ships is excused by this."""
    current = path.parent if path.is_file() else path
    while current != root and root in current.parents:
        if (current / "composer.json").is_file() or (current / "registration.php").is_file():
            return True
        current = current.parent
    return False


def renders_admin_markup(directory: Path) -> bool:
    """True when the package renders markup INSIDE the Nebula admin: an adminhtml
    template, layout/config XML, or a Nebula definition. The recursive glob finds
    `code/Vendor/Module/view` wherever a package puts it, which since 2026-08-06 is
    the same place in all nine.

    Two narrowings, each of which was a false positive before 2026-08-13:

      * `view/frontend` does not count. The rule exists because there is no Pro
        ADMIN theme; a package that renders only on the storefront renders inside
        the storefront theme and owes this one nothing.
      * static assets under `view/adminhtml/web/` do not count on their own.
        `nebula/magento2-storefront-core` ships five PNGs there — header-variant
        previews for a Magento system-config field, rendered by Magento's own
        admin. Shipping an admin image is not rendering inside Nebula's theme.

      * markup belonging to a NESTED package does not count. The walk stops where
        another manifest begins, because a package ships the files it owns and not
        the files of packages that happen to live inside its repository. Added
        2026-08-18, when the nine Pro repositories became one: the metapackage
        `qoliber/nebula-pro` suddenly "rendered admin markup" — nine packages' worth
        of it — while installing, as metapackages do, no files at all.

    All three keep the rule structural. None is an exemption list, so a package that
    later grows an admin template is caught automatically."""
    for view in directory.glob("**/view"):
        if not view.is_dir() or SKIP_DIRS & set(view.parts):
            continue
        if owned_by_a_nested_package(view, directory):
            continue
        admin = view / "adminhtml"
        if not admin.is_dir():
            continue
        for pattern in ("**/*.phtml", "**/*.xml", "**/*.json"):
            for path in admin.glob(pattern):
                if path.is_file() and "web" not in path.relative_to(admin).parts:
                    return True
    return False


def check_constraints(root: Path, problems: list[str], waived: list[str]) -> int:
    """Assert the constraint contract over every manifest in one package tree.

    Recursive on purpose — see the module docstring. `SKIP_DIRS` keeps the walk
    out of `vendor/` and `node_modules/` (other people's manifests) and out of
    `dev-tools/`, which is an isolated tool harness whose floor is set by
    phpunit rather than by Magento.

    Test fixtures are NOT skipped. `NebulaCrudGenerator`'s golden files are the
    manifest a generated module ships with, so they are subject to the same
    contract as a hand-written one: before this ran, the generator emitted
    `~8.1.0||~8.2.0||~8.3.0||~8.4.0` and would have handed every merchant who
    used it the same unreachable floor the estate had just finished removing.

    Returns the number of manifests inspected."""
    seen = 0
    for path in sorted(root.glob("**/composer.json")):
        if SKIP_DIRS & set(path.relative_to(root).parts):
            continue
        try:
            manifest = json.loads(path.read_text())
        except json.JSONDecodeError:
            continue  # already reported by check() for the packages it covers
        requires = manifest.get("require", {})
        if str(manifest.get("name", "")).startswith(FOREIGN_VENDOR):
            continue
        seen += 1

        # THE VENDOR CONTRACT IS CHECKED HERE AND NOT IN `check()`, and the reason is the whole
        # point of this walk: `check()` runs on the package ROOTS, which is fourteen manifests.
        # The storefront's nine packages are nested inside one of them, so a rule enforced there
        # would have passed while nine packages carried the wrong vendor — which is exactly the
        # state the estate was in until 2026-08-18. Measured when this landed: the rule missed
        # both mutations from `check()` and caught both from here.
        name = manifest.get("name", "")
        if (
            name
            and not name.startswith(SHIPPED_VENDORS)
            and not name.startswith(PLACEHOLDER_VENDOR)
        ):
            problems.append(
                f"  {path.relative_to(root.parent)}: is named {name!r}. Every package this "
                f"estate ships carries one of the {' '.join(SHIPPED_VENDORS)} vendors; which "
                f"repository it ships FROM is a separate question, and those stay on the "
                f"Siteation org."
            )

        source = str(path.relative_to(root.parent))
        waivers = waivers_of(manifest, source, problems)
        used: set[str] = set()
        for package, expected in REQUIRED_CONSTRAINTS.items():
            actual = requires.get(package)
            if actual is not None and actual != expected:
                reason = waivers.get(f"constraint:{package}")
                if reason is not None:
                    used.add(f"constraint:{package}")
                    waived.append(
                        f"  waived: {source} requires {package} "
                        f"{actual!r} rather than the estate's {expected!r}: {reason}"
                    )
                else:
                    problems.append(
                        f"  {source}: requires "
                        f"{package} {actual!r}, the estate's constraint is {expected!r}"
                    )
        # A tree root's `admin-markup` waiver is judged by `check()`, which is where that
        # rule fires. Anywhere else it can never fire, so carrying it is stale by position.
        exempt = {"admin-markup"} if path == root / "composer.json" else set()
        for rule in sorted(set(waivers) - used - exempt):
            problems.append(
                f"  {source}: waives {rule!r} but the finding does not occur. A stale "
                f"waiver is dead configuration nobody can tell from a load-bearing one; "
                f"remove it, and restore it with its reason if the divergence returns."
            )
    return seen


def admin_dependencies(trees: list[Path]) -> frozenset[str]:
    """The package names `nebula/admin` itself requires, read from its manifest among `trees`.

    A package the admin depends on cannot require the admin back: that is a circular dependency
    (`nebula/module-ui-bridge`, nebula-dev-tools#64 item 1). Empty when the admin is not checked
    out, in which case nothing is exempt and the rule stays as strict as it was."""
    for tree in trees:
        data = manifest_of(tree)
        if data and data.get("name") == FREE_THEME:
            return frozenset(data.get("require", {}))
    return frozenset()


def check(
    directory: Path,
    problems: list[str],
    waived: list[str],
    admin_requires: frozenset[str] = frozenset(),
) -> str:
    """Validate one package. Returns its Composer name for reporting.

    `admin_requires` is what `nebula/admin` requires; those packages are exempt from the
    admin-markup rule."""
    data = manifest_of(directory)
    label = directory.name

    if data is None:
        problems.append(f"  {label}: no composer.json")
        return label

    if "__parse_error__" in data:
        problems.append(f"  {label}: composer.json is not valid JSON ({data['__parse_error__']})")
        return label

    name = data.get("name", label)

    result = subprocess.run(
        VALIDATE, cwd=directory, capture_output=True, text=True
    )
    if result.returncode != 0:
        detail = (result.stdout + result.stderr).strip().replace("\n", "\n      ")
        problems.append(f"  {name}: composer validate failed\n      {detail}")

    if not data.get("license"):
        problems.append(
            f"  {name}: no `license` field. Composer reads the package as "
            f"unlicensed."
        )

    requires = data.get("require", {})

    # Malformed markers are reported by `check_constraints`, which validates every
    # manifest in the tree including this one; validating here again would say it twice.
    waivers = waivers_of(data, name, [])
    if (
        name != FREE_THEME
        and name not in admin_requires
        and renders_admin_markup(directory)
        and FREE_THEME not in requires
    ):
        reason = waivers.get("admin-markup")
        if reason is not None:
            waived.append(
                f"  waived: {name} renders admin markup without requiring "
                f"{FREE_THEME}: {reason}"
            )
        else:
            problems.append(
                f"  {name}: renders admin markup but does not require {FREE_THEME}. "
                f"There is no Pro admin theme, so it renders inside the free one and "
                f"has to say so."
            )
    elif "admin-markup" in waivers:
        problems.append(
            f"  {name}: waives 'admin-markup' but the finding does not occur. A stale "
            f"waiver is dead configuration nobody can tell from a load-bearing one; "
            f"remove it, and restore it with its reason if the divergence returns."
        )

    return name


def main(root: Path) -> int:
    if is_read_only_mirror(root):
        print(mirror_skip_note(root))
        return 0

    if shutil.which("composer") is None:
        print("error: composer not found on PATH", file=sys.stderr)
        return 1

    problems: list[str] = []
    waived: list[str] = []
    siblings, _ = estate_trees(root, include_self=False)
    admin_requires = admin_dependencies([root, *siblings])

    checked = [] if is_foreign_package(root) else [check(root, problems, waived, admin_requires)]
    manifests = check_constraints(root, problems, waived)
    for sibling in siblings:
        checked.append(check(sibling, problems, waived, admin_requires))
        manifests += check_constraints(sibling, problems, waived)

    # "0 findings" and "could not check" mean opposite things, and with no siblings on disk the
    # cross-repository half of this gate is the second one. Say which happened — as the LAST
    # line, because the gate runner reports a passing check by its tail (nebula-dev-tools#1).
    unchecked = (
        f"could not check the siblings: nothing is checked out beside {root.name}, so the "
        f"licence, theme, constraint and vendor contracts were held to this repository only."
        if not siblings
        else None
    )

    if problems:
        print("composer manifest check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        if waived:
            print("\n" + "\n".join(waived), file=sys.stderr)
        if unchecked:
            print(f"\n{unchecked}", file=sys.stderr)
        return 1

    print(
        f"composer manifests: {len(checked)} package(s) valid, "
        f"{manifests} manifest(s) on the constraint set."
    )
    for name in checked:
        print(f"  {name}")
    # Waived findings print on EVERY run, pass or fail. A waiver is a third state, not an
    # absence, and on a pass these are the tail lines the gate runner shows as the PASS
    # row's detail — the same seam the could-not-check notice uses, which stays last.
    for line in waived:
        print(line)
    if unchecked:
        print(unchecked)
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
