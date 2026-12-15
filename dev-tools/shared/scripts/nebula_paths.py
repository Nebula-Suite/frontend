#!/usr/bin/env python3
"""Which directories a file sits inside, asked of the tree rather than of the whole path.

WHY THIS EXISTS

Nine call sites across eight checks skipped files by testing a substring against each file's
ABSOLUTE path: `'/vendor/' in str(path)`, `'/tests/' in str(path)`, and so on. So a checkout that
merely LIVED under a directory with one of those names had every file beneath it skipped, and the
check passed having looked at nothing. `check_version_policy` was fixed first, on its own, as #31;
this is the same defect in the other eight, and the shared helper exists so there is one
implementation to be right rather than nine to keep in step.

WHAT THE MEASUREMENT SAID, BEFORE AND AFTER

Within a tree the two rules cannot disagree. A substring like `/vendor/` needs a slash on both
sides, and relative to the tree a top-level `vendor/` has nothing in front of it — except that the
absolute prefix always supplied one. Verified rather than argued, over every file in the three
checked-out repositories with each script's own fragment list: 104,256 files per script, eight
scripts, 834,048 classifications, ZERO disagreements. So this change is a no-op for every
placement that is not pathological, and that is measured rather than hoped.

Above the tree it is the whole defect, and the exposure is NOT uniform, which is the part that
would have been missed. Each script carries its own fragment list, so which parent directory name
blanks which script differs:

    under Test/          blanks 7 of 8      under .git/        blanks 5 of 8
    under node_modules/  blanks 7 of 8      under dist/        blanks 3 of 8
    under vendor/        blanks 7 of 8      under dev-tools/   blanks 2 of 8
    under tests/         blanks 5 of 8      under dev/         blanks 1 of 8

#31 was written about a checkout under `tests/`, and a fixture set built on that name reaches only
five of the eight: `check_xml_schemas`, `check_module_sequence` and `check_module_tests` carry no
`/tests/` at all. Verifying this class with a single `tests/` fixture would fix five, leave three,
and read as the class being closed. The selftest uses `Test/` and `node_modules/`, which between
them reach all eight.

WHAT IT DOES NOT COVER

Two checks also use absolute-path substrings for INCLUSION rather than exclusion: `/Plugin/` in
`check_html_surgery`, `/view/adminhtml/` and `/Controller/Adminhtml/` in `check_mass_actions`. A
false match there makes a check look at MORE and report a false positive, which is loud. Wrong in
the same way, a different argument, and deliberately left alone.
"""

from __future__ import annotations

from collections.abc import Iterable
from pathlib import Path


def directories_between(path: Path, tree: Path) -> tuple[str, ...]:
    """The directory names from `tree` down to `path`, excluding `path`'s own name.

    Raises ValueError when `path` is not under `tree`, deliberately. Every caller walks outward
    from the tree it passes, so that cannot happen by accident, and a check that started answering
    about a file it cannot place should stop rather than guess.
    """
    return path.relative_to(tree).parts[:-1]


def is_inside(path: Path, tree: Path, names: Iterable[str]) -> bool:
    """True when any of `names` matches a directory between `tree` and `path`.

    A name may be one segment (`vendor`) or several (`Test/Unit/_files`), in which case the
    segments must appear consecutively. Nothing above `tree` is consulted, which is the whole
    point: where a checkout lives cannot change what a check looks at.
    """
    directories = directories_between(path, tree)

    for name in names:
        wanted = tuple(part for part in name.strip("/").split("/") if part)
        if not wanted:
            continue
        span = len(wanted)
        if any(directories[i:i + span] == wanted for i in range(len(directories) - span + 1)):
            return True

    return False
