#!/usr/bin/env python3
"""Every mass action posts the field name its own controller reads, across the whole estate.

WHY THIS EXISTS

Nebula-Admin carries `MassActionFieldContractTest`, which holds a grid definition's massActions
to the controller behind each URL: the definition is the only place the two ends meet, the grid
builds `<field>[]` inputs (default `ids`), the controller asks `getParam()` for one name, and
when they disagree the POST succeeds, the controller finds nothing, and the admin is told to
select something they did select. Nothing throws and nothing logs.

That test resolves only controllers its own repository owns, by design: a definition pointing at
a foreign controller is declaring a foreign contract. The blind spot is the estate's other
repositories. Siteation_NebulaMenuManager's `Menu/MassDelete` lived in nebula-pro, read
`selected` while its grid posted `ids[]`, and was inert on every install for as long as it
existed (Nebula-Admin#152, fixed in nebula-pro#61). The one place all the repositories exist
side by side is an estate workspace, so the cross-repository half of the contract lives here,
with the sibling-half gates.

WHAT IT CHECKS

Every grid definition in every sibling repository (both module layouts: `code/<V>/<M>` and
`packages/<pkg>/code/<V>/<M>`), every `settings.massActions` entry in each:

    the controller behind the action's URL, resolved across ALL siblings, reads the field the
    definition declares (`ids` when it declares none), in its own source or an ancestor's.

Ancestor resolution follows the `extends` chain by file name, same-directory first, then the
estate-wide controller set — the same resolution the Admin test uses, because a family of mass
actions reads the request exactly once, in its abstract parent. A URL that resolves to no estate
controller is a foreign contract (core's `review/product/massDelete` wants `reviews`) and is
reported as skipped, not failed.

The defect shape this exists to catch: a controller reading only `selected` under a definition
that declares no field. That is Menu Manager's bug, and LandingPage's before it.

Usage:  python3 scripts/check_mass_actions.py [workspace-root]
Exit:   0 when every resolved action reads its declared field, 1 otherwise.
"""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)
from nebula_packages import estate_trees  # noqa: E402  (needs this directory on the path first)

EXCLUDED_DIRS = frozenset({"vendor", "node_modules", "Test", "tests", "dev-tools", "dev"})
MODULE_LAYOUT_GLOBS = ("code/*/*", "packages/*/code/*/*")


def fail(message: str) -> None:
    print(f"check_mass_actions: {message}", file=sys.stderr)
    sys.exit(1)


def trees_under(root: Path) -> list[Path]:
    """Every sibling repository beside the one the caller stands in.

    Same discovery as the other sibling-half gates. The root itself is included when it carries
    modules, which nebula-dev-tools does not; the check is meaningful only where siblings exist.
    """
    trees, _ = estate_trees(root)
    return trees


def module_dirs(tree: Path) -> list[Path]:
    found: list[Path] = []
    for pattern in MODULE_LAYOUT_GLOBS:
        found += [d for d in tree.glob(pattern) if d.is_dir()]
    return found


def files_under(module: Path, keep) -> list[Path]:
    return [
        path
        for path in module.rglob("*")
        if path.is_file()
        and not is_inside(path, module, EXCLUDED_DIRS)
        and keep(path)
    ]


def definition_files(module: Path) -> list[Path]:
    return files_under(
        module,
        lambda p: p.suffix == ".json" and "/view/adminhtml/" in str(p),
    )


def controller_files(module: Path) -> list[Path]:
    return files_under(
        module,
        lambda p: p.suffix == ".php" and "/Controller/Adminhtml/" in str(p),
    )


def mass_actions(definition: Path) -> list[dict]:
    try:
        parsed = json.loads(definition.read_text())
    except (json.JSONDecodeError, OSError):
        return []
    if not isinstance(parsed, dict):
        return []
    settings = parsed.get("settings")
    actions = settings.get("massActions", []) if isinstance(settings, dict) else []
    # A definition may declare `massActions: true` to inherit a default set, or list them.
    # Only a list carries per-action url/field to check.
    return [a for a in actions if isinstance(a, dict)] if isinstance(actions, list) else []


def resolve_controller(url: str, controllers: list[Path]) -> Path | None:
    """The controller file behind `front/controller/action`, resolved estate-wide.

    By file name rather than through the router, exactly as the Admin test resolves: the pair
    that has to agree is the definition and the file, and the router's front names cannot pick
    one repository out. Case-insensitive because the router matches path segments that way while
    the file carries the real casing.
    """
    parts = [p for p in url.strip("/").split("/") if p]
    if len(parts) < 3:
        return None
    suffix = f"/{parts[1]}/{parts[2]}.php".lower()
    for controller in controllers:
        if str(controller).lower().endswith(suffix):
            return controller
    return None


def source_with_ancestors(file: Path, controllers: list[Path]) -> str:
    """A controller's source plus every estate-owned ancestor's, following `extends` by name."""
    source = ""
    seen: set[Path] = set()
    current: Path | None = file

    while current is not None and current not in seen and current.is_file():
        seen.add(current)
        own = current.read_text()
        source += own

        match = re.search(r"\bclass\s+\w+\s+extends\s+\\?([\w\\]+)", own)
        if match is None:
            break

        parent_name = match.group(1).split("\\")[-1] + ".php"
        sibling = current.parent / parent_name
        if sibling.is_file():
            current = sibling
            continue

        current = next((c for c in controllers if c.name == parent_name), None)

    return source


def main(argv: list[str]) -> int:
    root = Path(argv[0]).resolve() if argv else Path(__file__).resolve().parent.parent

    trees = trees_under(root)
    siblings = [t for t in trees if t != root]

    all_controllers: list[Path] = []
    all_definitions: list[tuple[Path, Path]] = []  # (tree, definition)
    for tree in trees:
        for module in module_dirs(tree):
            all_controllers += controller_files(module)
            all_definitions += [(tree, d) for d in definition_files(module)]

    problems: list[str] = []
    checked = 0
    foreign = 0

    for tree, definition in sorted(all_definitions, key=lambda pair: str(pair[1])):
        for action in mass_actions(definition):
            url = str(action.get("url", ""))
            controller = resolve_controller(url, all_controllers)
            if controller is None:
                foreign += 1
                print(f"  skip  {url} resolves to no estate controller: a foreign contract, not ours to hold")
                continue

            field = str(action.get("field") or "ids")
            source = source_with_ancestors(controller, all_controllers)
            where = f"{tree.name}: {url}"

            if re.search(r"getParam\(\s*'" + re.escape(field) + r"'", source):
                checked += 1
                print(f"  ok    {where} posts {field}[] and {controller.name} reads it")
            else:
                problems.append(
                    f"  {where} posts {field}[] and {controller.name} never reads it "
                    f"(own source and estate ancestors searched), so the mass action is inert.\n"
                    f"    controller: {controller}\n    definition: {definition}"
                )

    if problems:
        print("mass-action contract check FAILED:\n", file=sys.stderr)
        print("\n".join(problems), file=sys.stderr)
        return 1

    print(
        f"mass actions: {checked} action(s) across {len(trees)} repositories read the field their "
        f"grid posts ({foreign} foreign contract(s) skipped)."
    )
    if not siblings:
        print(
            f"could not check the siblings: nothing is checked out beside {root.name}, so only this "
            f"repository's grid definitions could be checked."
        )
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
