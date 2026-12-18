#!/usr/bin/env python3
"""Where the packages are, when a repository is not the same thing as a package.

Every estate-level check discovers what to look at by reading the directory its own repository sits
in: `root.parent.iterdir()`, one entry per checkout. That was true of the whole estate until
2026-08-18, when the nine Nebula Pro repositories became one and their packages moved a level down
into `nebula-pro/packages/`.

The five checks that sweep the estate did not fail loudly at that point — they failed in the way
this estate keeps finding. `form-labels` and `a11y` reported that packages held to zero had
"stopped being swept". `test-deps` reported Magento modules as declared-but-unused, because the
tests that use them were no longer visible. `css-classes` called baseline entries stale, because
the templates using those classes were out of view. Each message was locally true and globally
misleading: nothing had been deleted, the sweep had simply stopped looking in the right place.

So discovery becomes one function, and a monorepo contributes its packages rather than itself. A
repository that carries `packages/*/composer.json` is a container; anything else is a package.
"""

from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path

NOT_A_PACKAGE = {".git", "node_modules", "vendor", "dist", ".vite", ".idea", ".vscode"}

# The GitHub organisation every estate repository is hosted under. Membership is decided by where a
# checkout pushes, NOT by what its manifest is named, and the difference is the whole point.
#
# `ESTATE_VENDORS` below is the obvious membership test and it is CIRCULAR: the manifest gate's job
# includes reporting a package whose vendor is not an estate vendor, so using the vendor to decide what
# to look at means the one package that rule exists to catch is the one excluded from the scan.
# Measured 2026-09-20 (nebula-dev-tools#48): `magento2-security-patches-249` is named
# `siteation/magento2-security-patches-249` and is flagged for exactly that; a vendor-based filter
# deletes the finding, silently. A rule that uses property X to decide membership can never fire on
# a violation of X. The remote is independent of every property the gates check, so it cannot.
ESTATE_ORG = "Siteation"
ESTATE_ORGS = (ESTATE_ORG, "Nebula-Suite")

# `git remote get-url` per candidate, asked once per process. The sweep calls this for every
# neighbour and several checks run in one `nebula-gates` invocation.
_REMOTE_CACHE: dict[Path, str | None] = {}

# How many excluded candidates a gate names before summarising. The list is printed on every
# run, so it has to stay one readable line; the count is always exact.
LISTED_EXCLUSIONS = 12

# The skip note is one line per process, not one per gate in a `nebula-gates` run.
_ANNOUNCED = False

# The vendors packages this estate ships carry. Used to tell an estate sibling from a stranger;
# see `estate_is_on_disk`. Two of them while the migration off `qoliber/` runs — see
# `SHIPPED_VENDORS` in check_composer_manifests.py, which owns the contract.
ESTATE_VENDORS = ("nebula/", "qoliber/")


# Owner, 2026-10-07: every `siteation/` package is a third party module, compatible with Nebula and
# used by the demo setup but not part of the project. Decided by vendor prefix, never a list, so a
# new one is foreign the day it is named. The estate contract (vendor, framework range, unit test
# floor, sweeps) does not apply to it.
FOREIGN_VENDOR = "siteation/"


# Repositories that mirror an upstream we do not own and must not push to, as `org/repo`. A mirror
# cannot gain tests, CI or manifest fixes without diverging from the upstream it copies, so the
# estate contract does not apply to it. Declared here and matched on the checkout's origin, never
# guessed from a repository description or a manifest: the same package name is the real, owned
# upstream elsewhere.
READ_ONLY_MIRRORS = frozenset({"siteation/module-nebula-ui-bridge"})


def is_read_only_mirror(tree: Path) -> bool:
    """Whether `tree` is a checkout of a declared read-only mirror. False without an origin."""
    url = _origin_url(tree)
    if url is None:
        return False
    slug = url.lower().replace(":", "/").removesuffix(".git").rstrip("/").split("/")[-2:]
    return "/".join(slug) in READ_ONLY_MIRRORS


def mirror_skip_note(tree: Path) -> str:
    """The `skip:` line a gate prints, as its last line, when it was handed a read-only mirror."""
    return f"skip: {tree.name} is a read-only mirror, outside the estate contract (READ_ONLY_MIRRORS in nebula_packages.py)"


def is_foreign_package(package: Path) -> bool:
    """Whether `package` declares a `siteation/` name and so sits outside the estate contract."""
    try:
        name = json.loads((package / "composer.json").read_text()).get("name", "")
    except (OSError, ValueError, AttributeError):
        return False

    return isinstance(name, str) and name.startswith(FOREIGN_VENDOR)


def _declares_estate_vendor(package: Path) -> bool:
    manifest = package / "composer.json"
    try:
        name = json.loads(manifest.read_text()).get("name", "")
    except (OSError, ValueError, AttributeError):
        return False

    return isinstance(name, str) and name.startswith(ESTATE_VENDORS)


def estate_packages(root: Path, include_self: bool = True) -> list[Path]:
    """Every package beside `root`, expanding a monorepo into the packages it contains.

    `include_self` is False for checks that ask "what is AROUND me" rather than "what is IN this
    checkout" — the split map, for instance, is about siblings only.
    """
    found: list[Path] = []
    trees, _ = estate_trees(root, include_self=include_self)
    for entry in trees:
        found.extend(packages_in(entry))
    return found


def _origin_url(tree: Path) -> str | None:
    """`tree`'s git origin, or None when it has none and when git cannot answer.

    Never raises. A missing git, a directory that is not a repository, and a repository with no
    `origin` are all "cannot vouch for this", not an error: a discovery helper that died on a
    stray directory would take every gate down with it.
    """
    if tree in _REMOTE_CACHE:
        return _REMOTE_CACHE[tree]

    url: str | None = None
    try:
        done = subprocess.run(
            ["git", "-C", str(tree), "remote", "get-url", "origin"],
            capture_output=True, text=True, timeout=10, check=False,
        )
        if done.returncode == 0 and done.stdout.strip():
            url = done.stdout.strip()
    except (OSError, subprocess.SubprocessError):
        url = None

    _REMOTE_CACHE[tree] = url
    return url


def is_estate_checkout(tree: Path) -> bool:
    """Whether `tree` is one of this estate's repositories.

    A git worktree inherits its parent's remote, so lane checkouts answer true without special
    handling. An estate clone with no remote answers FALSE and is therefore skipped, which is a
    real limit rather than a rounding: `estate_trees` returns it in the excluded list so a run
    says so out loud instead of quietly narrowing what it sweeps.
    """
    url = _origin_url(tree)
    if url is None:
        return False
    normalised = url.lower().replace(":", "/")
    return any(f"/{org.lower()}/" in normalised for org in ESTATE_ORGS)


def _candidates(root: Path, _include_self: bool) -> list[Path]:
    """Every directory that might be an estate repository, before the predicate runs.

    `root.parent` only, which is the set these call sites already used, with a `composer.json`
    still required. This change is the PREDICATE, not the position: it removes strangers and adds
    nothing, so no gate starts reading a tree it was not reading yesterday.

    WHY NOT ALSO `package-source/` INSIDE INSTALLS, which was the plan

    The argument for it is that installs are excluded here and the canonical clones of
    Nebula-Admin, nebula-storefront and nebula-pro live inside one (`nebula-dev/package-source/`),
    with no `~/Developer/Nebula-Admin` anywhere. Measured, the argument does not hold and the
    change is not free:

    * Coverage of all three survives without it. `nebula-admin-laneb`, `nebula-frontend-lane{b,c,d}`
      and `nebula-pro-lane{b,d}` are siblings with Siteation origins, so every estate repository is
      still swept. They sit on feature branches, but so does the canonical clone, and that was
      already true before this change.
    * Adding them multiplies what every sweep sees. Nebula-Admin is reachable through three
      installs, so it would be swept FOUR times, and the checks that do not recurse would report
      each finding four times. `check_composer_manifests` already recurses into installs and so
      already sees those trees; the other six do not.

    So it is a behaviour change rather than a scoping fix, it is the one where being wrong costs
    coverage rather than noise, and it belongs in its own change. nebula-dev-tools#48.
    """
    found: list[Path] = []
    seen: set[Path] = set()

    def offer(tree: Path) -> None:
        if not tree.is_dir() or not (tree / "composer.json").is_file():
            return
        resolved = tree.resolve()
        if resolved in seen:
            return
        seen.add(resolved)
        found.append(tree)

    try:
        neighbours = sorted(root.parent.iterdir())
    except OSError:
        neighbours = []

    for entry in neighbours:
        if not entry.is_dir() or entry.name in NOT_A_PACKAGE or entry.name.startswith("."):
            continue
        if entry != root:
            offer(entry)

    return found


def estate_trees(root: Path, include_self: bool = True) -> tuple[list[Path], list[str]]:
    """The estate repositories near `root`, and a line per candidate left out.

    The second element is not diagnostics. An exclusion rule that silently matches nothing leaves
    every gate passing and the fix looking delivered, which is worse than the over-broad sweep it
    replaces: over-broad is loud and gets questioned, over-narrow is quiet and does not. Callers
    print it unconditionally.
    """
    kept: list[Path] = []
    excluded: list[str] = []

    # The root is never tested. You are standing in it and you asked it to check itself, so
    # membership is not the question — and getting this wrong is the failure this whole change
    # exists to prevent. A fresh clone with no remote, a fork whose origin is not the estate org,
    # or a CI checkout without one would otherwise drop the ROOT from its own sweep and pass
    # having read nothing. Found by the version-policy selftest, whose fixtures are plain
    # directories rather than repositories, which is exactly the shape that exposes it.
    if include_self and (root / "composer.json").is_file():
        kept.append(root)

    for tree in _candidates(root, include_self):
        if tree.resolve() == root.resolve():
            continue
        if is_foreign_package(tree):
            excluded.append(f"{tree.name} (foreign {FOREIGN_VENDOR} package)")
            continue
        if is_read_only_mirror(tree):
            excluded.append(f"{tree.name} (read-only mirror)")
            continue
        if is_estate_checkout(tree):
            kept.append(tree)
            continue
        url = _origin_url(tree)
        why = f"origin {url}" if url else "no git origin"
        excluded.append(f"{tree.name} ({why})")

    _announce(excluded)
    return kept, excluded


def _announce(excluded: list[str]) -> None:
    """Say what was skipped, once per process, on stderr.

    Emitted here rather than left to each caller for two reasons. Seven gates consume this and
    each formats its own summary; the runner reports a passing check by its TAIL
    (nebula-dev-tools#1), so a note appended by a caller would either be swallowed or become the
    line the runner quotes. And a requirement that has to be re-implemented seven times is a
    requirement that will be missing from the eighth.

    stderr keeps it out of the summary a gate prints on stdout while still reaching the log.
    Unconditional by design: an exclusion rule matching nothing leaves every gate passing and the
    fix looking delivered, which is quieter and therefore worse than the over-broad sweep it
    replaces.
    """
    global _ANNOUNCED
    if _ANNOUNCED:
        return
    _ANNOUNCED = True

    note = excluded_note(excluded)
    print(note if note else f"every neighbour carries a {' or '.join(ESTATE_ORGS)} origin; nothing skipped",
          file=sys.stderr)


def excluded_note(excluded: list[str]) -> str | None:
    """The one line a gate prints about what it did not look at, or None when it looked at all."""
    if not excluded:
        return None

    shown = sorted(excluded)
    head = ", ".join(shown[:LISTED_EXCLUSIONS])
    rest = len(shown) - LISTED_EXCLUSIONS
    if rest > 0:
        head += f", and {rest} more"
    return f"not swept ({len(shown)}): {head}"


def sibling_note(root: Path, what: str) -> str | None:
    """The runner's partial line when the estate is not beside `root`, else None.

    A sweep with no siblings has not failed and has not skipped: it answered correctly about this
    repository and about nothing else. Printing this as the LAST line is how a check tells
    `bin/nebula-gates` to report a partial rather than a pass, so the summary cannot round a
    single-checkout run up to an estate-wide one. `what` completes the sentence and should name
    what went unchecked, not repeat that siblings are missing.
    """
    if estate_is_on_disk(root):
        return None
    return f"could not check the siblings: nothing is checked out beside {root.name}, so {what}"


def estate_is_on_disk(root: Path) -> bool:
    """Whether the sibling checkouts an estate sweep needs are actually here.

    A sweep answers "is this declared thing used ANYWHERE" by reading `root.parent`, so its answer
    is only as complete as the directory the repository happens to sit in. On a developer machine
    that is the whole estate. In CI it is one checkout, and the sweep then reports the exact false
    positives this module's header describes — declarations unused, baselines stale — because the
    code using them was never on disk to be found.

    Measured 2026-08-21: with the workflows re-enabled, CI called two `magento-test-deps.json`
    entries dead and six `css-classes-baseline.txt` lines stale. Every one of them covers usage in
    nebula-pro. Both files exist once in the whole estate, in Nebula-Admin, so a single-checkout run
    can never see what they are for. Acting on either message deletes a correct declaration.

    A sweep that cannot see the estate should say so rather than answer, which is what the runner
    does with this. The same bargain as the surrounding-Magento-install skips: a skip is not a pass.

    AN ESTATE SIBLING, NOT ANY SIBLING. Until 2026-09-01 this answered true for any directory with
    a composer.json, and that is only the same question inside `clean-nebula`, where every sibling
    IS the estate. Symlinked into a merchant install the neighbours are the merchant's modules and
    somebody else's shipping extension, so the sweeps ran with nebula-pro nowhere on disk and
    reported precisely the six stale `css-classes-baseline.txt` lines this docstring already names
    as the false positive to expect. The test is the vendor every estate package carries, so a
    neighbour that is not ours cannot vouch for one that is.
    """
    try:
        siblings = list(root.parent.iterdir())
    except OSError:
        return False

    for entry in siblings:
        if entry == root or not entry.is_dir():
            continue
        if entry.name in NOT_A_PACKAGE or entry.name.startswith("."):
            continue
        if any(_declares_estate_vendor(package) for package in packages_in(entry)):
            return True
    return False


# Where a monorepo keeps its packages. A repository can say so in `dev-tools/layout.json`
# (`{"packages_dir": "src"}`); without that, the first of these that holds package manifests wins.
PACKAGE_DIRS = ("packages", "src")


def packages_dir(root: Path) -> str:
    """The directory name, relative to `root`, that holds the repository's packages.

    Config first, then the first conventional name with a `*/composer.json` inside. A repository with
    neither answers `packages`, so every consumer that predates this keeps its behaviour.
    """
    config = root / "dev-tools" / "layout.json"
    if config.is_file():
        try:
            declared = json.loads(config.read_text()).get("packages_dir")
        except (OSError, ValueError):
            declared = None
        if isinstance(declared, str) and declared.strip("/"):
            return declared.strip("/")
    for name in PACKAGE_DIRS:
        if any((root / name).glob("*/composer.json")):
            return name
    return PACKAGE_DIRS[0]


THEME_DIR = "design/adminhtml/Nebula/backend"


def theme_dir(root: Path) -> str:
    """The admin theme's directory relative to `root`: `dev-tools/layout.json` `theme_dir`, else the
    classic `design/adminhtml/Nebula/backend`."""
    config = root / "dev-tools" / "layout.json"
    if config.is_file():
        try:
            declared = json.loads(config.read_text()).get("theme_dir")
        except (OSError, ValueError):
            declared = None
        if isinstance(declared, str) and declared.strip("/"):
            return declared.strip("/")
    return THEME_DIR


def package_manifests(root: Path) -> list[Path]:
    """Every `<packages dir>/<name>/composer.json` of the repository, sorted."""
    return sorted((root / packages_dir(root)).glob("*/composer.json"))


def packages_in(repository: Path) -> list[Path]:
    """The packages a repository contributes: its own nested ones, or itself.

    Foreign packages and read-only mirrors are dropped here, root included, so every gate that walks packages skips them
    without knowing the rule."""
    nested = [m.parent for m in package_manifests(repository)]
    return [p for p in nested or [repository]
            if not is_foreign_package(p) and not is_read_only_mirror(p)]


# Directories a search for the repository's own files must not wander into: built output and
# installed dependencies hold copies of what the sources already say.
BUILT_OR_INSTALLED = {"vendor", "node_modules", "dist", ".git"}


def is_module_monorepo(root: Path) -> bool:
    """Whether `root` is a repository whose packages ARE Magento modules, like nebula-frontend.

    Those sit at `packages/<name>/` with `etc/module.xml`, `view/` and `Test/Unit/` directly inside.
    Nebula-Admin and Nebula Pro hold `code/<Vendor>/<Module>/` instead and are not this. The classic `design/` admin
    theme directory is excluded as well, so a checkout that ships both is still read as the admin.

    Such a repository answers about itself: its templates, stylesheets and tests are all in the
    checkout, and a sibling's would only add other repositories' usage to its ledger.
    """
    if (root / THEME_DIR).is_dir():
        return False
    return any(root.glob(f"{packages_dir(root)}/*/etc/module.xml"))


def own_files(root: Path, pattern: str) -> list[Path]:
    """Every file under `root/packages` matching `pattern`, built output and dependencies skipped."""
    return sorted(
        path for path in (root / packages_dir(root)).rglob(pattern)
        if not set(path.relative_to(root).parts) & BUILT_OR_INSTALLED
    )
