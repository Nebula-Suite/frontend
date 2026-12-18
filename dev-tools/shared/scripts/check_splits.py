#!/usr/bin/env python3
"""Assert the split map agrees with what is on disk, in both directions.

The read-only mirrors are generated from `dev-tools/splits.json`. Nothing about that file is
self-checking: a prefix that no longer exists produces a split of nothing, and `git subtree
split` is perfectly happy to make an empty history. The mirror would then be pushed, look
like a real repository, and contain no module. **A split that has silently stopped working
looks exactly like one that has nothing to push**, which is the same shape as the gates that
narrowed when this repository absorbed two packages.

So this checks five things, each of which has a failure mode that is invisible otherwise:

  1. Every prefix exists.
  2. Every prefix carries a composer.json (or `git subtree split` yields a directory Composer
     cannot install).
  3. That manifest's `name` matches the package the map claims, so a copy-paste in either
     file is caught rather than published.
  4. Every split candidate on disk is either in the map or in `not_split` with a reason.
     Adding a package and forgetting the map is how a package stops being published without
     anyone deciding that. Discovery speaks every consumer's layout: in-tree Magento modules
     (`code/<Vendor>/<Module>`), adminhtml themes (`design/<area>/<Vendor>/<theme>`), and
     monorepo packages (`packages/<name>`). The first version of this direction knew only the
     first shape, so in nebula-pro it matched nothing, exempted everything, and a map listing
     ten of eleven packages read as complete for weeks (#42).
  5. Discovery itself found something. A non-empty map over a tree where discovery matches
     nothing means direction 4 checked nothing, and that silence is the exact defect this
     gate exists to prevent. A layout this script cannot see fails loudly here instead of
     passing quietly.

On success the output names what was compared, one line per mapped prefix and per deliberate
exception, rather than printing a count. "10 prefixes, all present" was true for weeks while
the eleventh package sat outside the map; a count that cannot be wrong is not evidence.

Usage:  python3 scripts/check_splits.py [package-root]
Exit:   0 consistent or no dev-tools/splits.json (a consumer that publishes no splits), 1 otherwise.
"""

from __future__ import annotations

import json
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import is_read_only_mirror, mirror_skip_note, packages_in  # noqa: E402  (needs the scripts dir on the path first)

# The layouts a split candidate can take, besides `packages/<name>`. Anything registerable
# lives at the parent of its registration.php.
REGISTRATION_SHAPES = ("code/*/*/registration.php", "design/*/*/*/registration.php")


def split_candidates(root: Path) -> set[str]:
    """Every prefix on disk that could be split, across all consumer layouts."""
    found = {
        str(marker.parent.relative_to(root))
        for pattern in REGISTRATION_SHAPES
        for marker in root.glob(pattern)
    }
    found |= {str(package.relative_to(root)) for package in packages_in(root) if package != root}
    return found


def main(root: Path) -> int:
    if is_read_only_mirror(root):
        print(mirror_skip_note(root))
        return 0

    # dev-tools/ is where a consumer keeps its gate data, now that the scripts themselves ship in
    # qoliber/nebula-dev-tools. The split map is the consumer's: it names that repository's own
    # mirrors.
    config = root / "dev-tools" / "splits.json"
    if not config.is_file():
        print(f"skip: no splits.json, skipped. {root.name} publishes no per-module mirrors.")
        return 0

    data = json.loads(config.read_text())
    splits = data["splits"]
    not_split = data.get("not_split", {})
    problems: list[str] = []

    mapped_prefixes = set()

    for entry in splits:
        prefix, package = entry["prefix"], entry["package"]
        mapped_prefixes.add(prefix)
        directory = root / prefix

        if not directory.is_dir():
            problems.append(
                f"  {package}: prefix {prefix} does not exist. Splitting it would push an "
                f"empty mirror, which is indistinguishable from one with nothing new."
            )
            continue

        manifest = directory / "composer.json"
        if not manifest.is_file():
            problems.append(
                f"  {package}: {prefix} has no composer.json, so the split produces a "
                f"directory Composer cannot install."
            )
            continue

        declared = json.loads(manifest.read_text()).get("name")
        if declared != package:
            problems.append(
                f"  {package}: {prefix}/composer.json declares '{declared}'. The map and the "
                f"manifest disagree about what this package is called."
            )

    # Anything splittable on disk has to be a deliberate choice, in one file or the other.
    on_disk = split_candidates(root)
    for prefix in sorted(on_disk):
        if prefix not in mapped_prefixes and prefix not in not_split:
            problems.append(
                f"  {prefix}: is a split candidate but is neither in splits nor in not_split. "
                f"Add it to one, with a reason if the answer is 'not published'."
            )

    # A map over a tree discovery cannot see means the direction above checked nothing.
    if splits and not on_disk:
        problems.append(
            "  discovery found no split candidates on disk (looked for "
            f"{', '.join(REGISTRATION_SHAPES)} and packages/*/composer.json), so nothing "
            "guards against a package missing from the map. Either the tree uses a layout "
            "this check does not know, and the check must learn it, or the map describes a "
            "tree that is not here."
        )

    for prefix in sorted(not_split):
        if not (root / prefix).is_dir():
            problems.append(
                f"  {prefix}: listed in not_split but no longer exists. Remove the entry "
                f"rather than leaving a reason for a decision nobody has to make."
            )
        if prefix in mapped_prefixes:
            problems.append(f"  {prefix}: is in splits AND not_split. One of the two is wrong.")

    if problems:
        print("split map check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        return 1

    print("split map and tree agree in both directions:")
    for entry in sorted(splits, key=lambda e: e["prefix"]):
        print(f"  {entry['prefix']} -> {entry['package']}")
    for prefix in sorted(not_split):
        print(f"  {prefix}: deliberately not split")
    return 0


if __name__ == "__main__":
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else ".").resolve()))
