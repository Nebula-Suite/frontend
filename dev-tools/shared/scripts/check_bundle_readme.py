#!/usr/bin/env python3
"""A metapackage's README lists exactly the packages its composer.json requires.

WHY THIS EXISTS

`qoliber/nebula-pro` is a metapackage: it contains no code, and its entire product is a `require`
block plus a README explaining what a buyer gets for their money. Those two are the whole package,
they are edited at different times for different reasons, and nothing has ever compared them.

The drift is invisible in both directions and expensive in one. A member added to `require` and not
to the README installs something the buyer was never told about. A member listed in the README and
not required is a feature the buyer paid for and did not receive — and the first person to notice is
the buyer.

Neither `composer validate` nor any other gate reads a README. The manifest gate reads every
`composer.json` in the estate and has no opinion about prose; the OKF validator reads the knowledge
bundle and not the shipping documentation.

WHAT IT CHECKS

For every metapackage found (the root and its siblings, as the manifest gate does):

  * every package in `require` appears in the README's member table
  * every package in that table is in `require`
  * the table has exactly as many rows as there are members, so a duplicated row cannot mask a
    missing one

The member table is the structured part of the README and the only part with a mechanical
correspondence to the manifest. That is deliberate: a gate that tried to read the prose would either
be a regular expression over English, which rots at the first rewrite, or a set of hardcoded
sentences, which is worse — a check that silently stops applying the day somebody rephrases.

WHAT IT DOES NOT CHECK, AND WHY THAT IS WORTH KNOWING

Prose claims. Writing this gate on 2026-08-14 found two of them stale in exactly the way it cannot
guard: the README said a shop "installs one thing instead of six" when there were nine members, and
that "two members carry the `siteation/` vendor prefix" when every one of the nine is `qoliber/`.
Both were corrected in the same change. The table check would have caught neither, and no
reasonable gate would have. A number in a sentence is a documentation review's job.

Usage:  python3 scripts/check_bundle_readme.py [workspace-root]
Exit:   0 when every metapackage's README agrees with its require, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_trees  # noqa: E402  (needs this directory on the path first)

# A row of the member table: | `vendor/package` | what it adds |
TABLE_ROW = re.compile(r"^\|\s*`([a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*)`\s*\|")

# Requirements that are not bundle members: the platform, not the product.
PLATFORM = ("php", "magento/", "ext-", "lib-", "composer")


def members(manifest: dict) -> set[str]:
    """The packages a metapackage bundles, as opposed to the platform it runs on."""
    return {
        name
        for name in manifest.get("require", {})
        if not name.startswith(PLATFORM)
    }


def _cells(line: str) -> list[str]:
    return [cell.strip() for cell in line.strip().strip("|").split("|")]


def table_rows(readme: Path, metapackage: str = "") -> tuple[list[str], set[str]]:
    """Package names in the README's member table, in order with duplicates kept, and the ones the
    table marks as not shipped in the bundle.

    Two shapes are read. The classic one has the `vendor/package` in the first column. A monorepo
    README lists its directories first and carries a `Composer package` column and a `Ships in`
    column; a row whose `Ships in` names something other than `metapackage` (`optional`,
    `development fixture`) is a package of the repository the bundle deliberately does not require.
    """
    listed: list[str] = []
    outside: set[str] = set()
    package_at = ships_at = None
    for line in readme.read_text().splitlines():
        if not line.startswith("|"):
            package_at = ships_at = None
            continue
        cells = _cells(line)
        lowered = [cell.lower() for cell in cells]
        if "composer package" in lowered:
            package_at = lowered.index("composer package")
            ships_at = lowered.index("ships in") if "ships in" in lowered else None
            continue
        if package_at is not None:
            found = re.fullmatch(r"`([a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*)`", cells[package_at]) if package_at < len(cells) else None
            if not found:
                continue
            listed.append(found.group(1))
            if ships_at is not None and ships_at < len(cells) and cells[ships_at] != metapackage:
                outside.add(found.group(1))
        elif match := TABLE_ROW.match(line):
            listed.append(match.group(1))
    return listed, outside


def check(directory: Path, problems: list[str]) -> str | None:
    manifest_path = directory / "composer.json"
    if not manifest_path.is_file():
        return None

    try:
        manifest = json.loads(manifest_path.read_text())
    except json.JSONDecodeError:
        return None

    if manifest.get("type") != "metapackage":
        return None

    name = manifest.get("name", directory.name)
    readme = directory / "README.md"

    if not readme.is_file():
        problems.append(
            f"  {name}: is a metapackage with no README. Its require block and its README are the "
            f"whole product; one of them is missing."
        )
        return name

    declared = members(manifest)
    listed, outside = table_rows(readme, name)

    if not listed:
        problems.append(
            f"  {name}: the README has no member table, so nothing tells a buyer what the bundle "
            f"contains. Expected a table whose first column is a `vendor/package` in backticks."
        )
        return name

    for package in sorted(declared - set(listed)):
        problems.append(
            f"  {name}: requires {package} and does not list it. A shop installs it without "
            f"being told."
        )

    for package in sorted(set(listed) - declared - outside):
        problems.append(
            f"  {name}: lists {package} and does not require it. A buyer pays for it and does "
            f"not receive it."
        )

    if len(listed) != len(set(listed)):
        repeated = sorted({p for p in listed if listed.count(p) > 1})
        problems.append(
            f"  {name}: the member table repeats {', '.join(repeated)}. A duplicate row makes the "
            f"count agree while a member is missing."
        )

    return name


def main(root: Path) -> int:
    problems: list[str] = []
    checked = [name for name in [check(root, problems)] if name]

    siblings, _ = estate_trees(root, include_self=False)
    for sibling in siblings:
        if (name := check(sibling, problems)) is not None:
            checked.append(name)

    # Both metapackages live in sibling repositories, so with nothing checked out beside this one
    # the gate has usually asked nothing at all — and when the root IS a metapackage, it has
    # answered for one repository while looking as if it answered for the estate. Said as the
    # LAST line, because the gate runner reports a passing check by its tail (nebula-dev-tools#1).
    unchecked = (
        f"could not check the siblings: nothing is checked out beside {root.name}, so only this "
        f"repository could contribute a bundle README."
        if not siblings
        else None
    )

    if problems:
        print("bundle README check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        if unchecked:
            print(f"\n{unchecked}", file=sys.stderr)
        return 1

    if not checked:
        print("skip: no metapackage here or beside it, so there is no bundle README to check.")
        return 0

    print(f"bundle READMEs: {len(checked)} metapackage(s) agree with their require.")
    for name in checked:
        print(f"  {name}")
    if unchecked:
        print(unchecked)
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
