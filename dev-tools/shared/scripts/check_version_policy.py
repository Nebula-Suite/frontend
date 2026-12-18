#!/usr/bin/env python3
"""One version per repository: every manifest inside a tree agrees, or none of them carries one.

WHY THIS EXISTS

The estate ran two version policies at once and enforced neither.

`qoliber/nebula-frontend` ships nine packages and not one of them declares a `version`: the git
tag carries it, which is what Composer documents and what makes a release one act. The admin
declares it twenty-seven times — once in the repository root, once in each of its twenty-five
nested module manifests, and once in the theme package — and each of the ten Pro and tooling
repositories declares it once more. Thirty-seven copies of one string, edited by hand, compared by
nothing.

The failure is not that a number is wrong. It is that a release edits twenty-seven files and any
one of them can be missed, and the miss is invisible: Composer resolves whatever each manifest says, so
a module left at the previous version installs, works, and reports itself as something it is not.
`qoliber/nebula-menu-manager` is already at `1.0.0` while everything beside it is at `1.0.0-rc1` —
correct, because it is a repository of its own and repositories are independent, and indisting-
uishable from the mistake this gate exists to catch.

WHAT IT CHECKS

Lockstep WITHIN a repository, which is the half that can be enforced without changing how anything
resolves:

    every composer.json in one tree declares the same version as that tree's root manifest,
    or every one of them declares none.

Both shapes are legitimate and the estate ships both. What is not legitimate is a mixture: a root
that names a version and a member that names a different one, or a member that names one when the
root does not. Either way two files disagree about what the same release is.

Independence BETWEEN repositories is deliberate and is not checked. The three products have no code
dependency on each other, and `qoliber/nebula-pro` requiring its members with `*` is what lets a
shop hold one back.

AN EXAMPLE IS NOT A MEMBER

`dev/examples/` is exempt, and the exemption is reported rather than silent.

The lockstep rule is right for the packages the estate SHIPS: a member that declares no version
resolves as `dev-<branch>` rather than as the release. An example is not a member. Nobody installs
`dev/examples/NebulaExtensionExample`, it is copied, and the manifest it was made to be copied
from declared `1.0.0-rc2` because this gate required it to. An extension author who copies it
inherits our release number in their own package, and then either notices and deletes it or ships
a package claiming a version that has nothing to do with them.

The owner accepted the same reasoning for the same file's dependencies on 2026-09-18: whatever
shape the example has is the shape every extension author reproduces, so its contents are a
documentation decision as much as a technical one. Nebula-Admin#283 resolved the version half the
other way, by bumping the example along with the twenty-eight real manifests, which was correct
under the rule as written and is what this section changes (nebula-dev-tools#28).

The counter-argument is real and is why the exemption prints. A version in the example is one more
thing an author must remember to change; a missing version is one more thing that differs between
the example and a real package, and the example is also a fixture the gates themselves read. What
is not defensible is either of those being decided by a skip nobody can see, which is how this
repository has lost coverage before.

The exemption RELAXES and nothing more. This gate only ever compares a manifest to its tree's
root, so removing manifests from the comparison cannot fail anything that passes today, which is
what the merge-compatibility rule in the README requires of a gate change. The stricter shape,
asserting that an example must NOT declare a version, would red Nebula-Admin's `main` the moment
it merged, because the field is still there. It is the next step and it belongs behind the
consumer change that removes the field.

WHY IT DOES NOT DEMAND THAT THE FIELDS BE DROPPED

The plan's recommendation is to drop `version` everywhere and let the tag carry it, as NFT does.
That is one step further than this gate goes, and deliberately so: in this estate the field is load-
bearing. Nebula is installed through Composer PATH repositories, where a package with no `version`
and no tag resolves as `dev-<branch>`, and `check_composer_manifests.py` already records the field
as intentional for exactly that reason. NFT gets away without it because the consuming install
names its versions explicitly, in the path repository's own `versions` map.

So dropping the fields is not a change to these packages. It is a change to every install that
consumes them, and it belongs with the metapackage conversion (P1-G3), where the packages become
individually installable and can carry real tags. Until then this gate holds the twenty-seven
copies to one value, which is the part of the policy that has a failure mode today.

Usage:  python3 scripts/check_version_policy.py [workspace-root]
Exit:   0 when every tree is internally consistent, 1 otherwise.
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)
from nebula_packages import estate_trees  # noqa: E402  (needs this directory on the path first)

# Generator fixtures are expected OUTPUT, not shipped packages: they carry a manifest because the
# thing under test writes one, and holding them to the estate's version would assert that a
# generator stamps today's release into everything it emits.
#
# MATCHED AS DIRECTORY NAMES BENEATH THE TREE, never as text in the absolute path. Until
# 2026-09-19 these were the substrings "/vendor/", "/tests/" and so on, tested against the whole
# path, so a checkout that merely LIVED under a directory with one of those names had every
# manifest beneath it skipped. The gate then reported the root it adds back unconditionally and
# passed:
#
#     $ cd ~/tests/estate/Repo && check_version_policy.py .     # root 1.0.0, member 0.9.0
#     version policy: 1 repositor(ies), 1 manifest(s), 0 with more than one manifest to compare,
#     each tree internally consistent (1.0.0).
#     exit 0
#
# A real disagreement, reported as a pass, in a line that reads like a small repository rather
# than like a walk that found nothing. Cloning into `~/dev-tools/` was enough to buy it (#31).
EXCLUDED_DIRS = frozenset({"vendor", "node_modules", "Test", "tests", "dev-tools"})

# Kept apart from EXCLUDED_DIRS on purpose: these are counted and printed, because an example is
# exempt for a reason somebody argued rather than because the walk never reached it. See the
# module docstring. Two CONSECUTIVE segments, so `dev/examples/Thing` is exempt and a directory
# called `examples` somewhere else is not; `is_inside` reads a "/"-joined name that way.
EXAMPLE_DIRS = "dev/examples"


def is_excluded(manifest: Path, tree: Path) -> bool:
    return is_inside(manifest, tree, EXCLUDED_DIRS)


def is_example(manifest: Path, tree: Path) -> bool:
    return is_inside(manifest, tree, [EXAMPLE_DIRS])


def manifests_of(tree: Path) -> list[Path]:
    """Every shipped composer.json inside one repository, the root's first."""
    found = sorted(
        path
        for path in tree.rglob("composer.json")
        if not is_excluded(path, tree) and not is_example(path, tree)
    )

    root = tree / "composer.json"

    return [root] + [path for path in found if path != root] if root.is_file() else found


def examples_of(tree: Path) -> list[Path]:
    """The manifests this gate deliberately does not hold to the tree's version."""
    return sorted(
        path
        for path in tree.rglob("composer.json")
        if not is_excluded(path, tree) and is_example(path, tree)
    )


def declared_version(manifest: Path) -> str | None:
    try:
        return json.loads(manifest.read_text()).get("version")
    except (json.JSONDecodeError, OSError):
        return None


def trees_under(root: Path) -> list[Path]:
    """The repository the caller is standing in, and every sibling repository beside it.

    Same discovery as `check_composer_manifests.py` and the `pro` phpunit suite: a bare CI checkout
    has no siblings and simply checks itself — and the run says so, for the reason recorded in
    nebula-dev-tools#1: a lockstep check over one tree looks exactly like one over thirteen.
    """
    trees, _ = estate_trees(root)
    return trees


def check(tree: Path, problems: list[str]) -> tuple[int, str | None]:
    """Returns how many manifests were read and the version the tree agrees on (None = untagged)."""
    manifests = manifests_of(tree)
    if not manifests:
        return 0, None

    expected = declared_version(manifests[0])

    for manifest in manifests[1:]:
        found = declared_version(manifest)
        if found == expected:
            continue

        where = manifest.relative_to(tree.parent)
        if expected is None:
            problems.append(
                f"  {where}: declares version {found}, but {tree.name} carries no version at all "
                f"— its tag is the release, and this field will outlive it."
            )
        elif found is None:
            problems.append(
                f"  {where}: declares no version, but {tree.name} is at {expected} "
                f"— a member with no version resolves as a branch, not as the release."
            )
        else:
            problems.append(
                f"  {where}: declares version {found}, but {tree.name} is at {expected} "
                f"— two files disagree about what one release is."
            )

    return len(manifests), expected


def main(root: Path) -> int:
    problems: list[str] = []
    trees = trees_under(root)

    if not trees:
        print("skip: no composer.json here or beside it, so there is no tree to be consistent.")
        return 0

    read = 0
    multi: list[int] = []
    versions: dict[str, str] = {}
    exempt: list[Path] = []

    for tree in trees:
        count, version = check(tree, problems)
        read += count
        multi.append(count)
        exempt += examples_of(tree)
        if count:
            versions[tree.name] = version or "untagged"

    # One tree on disk means the sibling repositories' lockstep went unchecked, which is not the
    # same thing as holding. Said as the LAST line, because the gate runner reports a passing
    # check by its tail (nebula-dev-tools#1).
    unchecked = (
        f"could not check the siblings: nothing is checked out beside {root.name}, so version "
        f"lockstep was held to this repository only."
        if len(trees) == 1
        else None
    )

    if problems:
        print("version policy check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        print(
            "\nOne version per repository. Lockstep within a tree; between trees, "
            "independence is the policy and is not checked.",
            file=sys.stderr,
        )
        if unchecked:
            print(f"\n{unchecked}", file=sys.stderr)
        return 1

    distinct = sorted(set(versions.values()))
    # A repository with one manifest has nothing to be inconsistent with, so it passes without
    # being asked anything. Eight of the Pro repositories are that shape today, and reporting the
    # pass without saying so is the "0 failed over a run that asked nothing" this estate keeps
    # being bitten by. The number that matters is how many trees had two files to compare.
    compared = sum(1 for count in multi if count > 1)
    # The exempt manifests are named, not tallied. A count says coverage was given up; the paths
    # say which files, which is the only form in which somebody can disagree with the decision.
    examples = (
        " Not held to any tree's version, because an example is not a member: "
        + ", ".join(str(path.relative_to(root.parent)) for path in exempt)
        + "."
        if exempt
        else ""
    )

    print(
        f"version policy: {len(trees)} repositor(ies), {read} manifest(s), "
        f"{compared} with more than one manifest to compare, each tree internally consistent "
        f"({', '.join(distinct)}).{examples}"
    )
    if unchecked:
        print(unchecked)
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
