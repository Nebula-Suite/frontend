#!/usr/bin/env python3
"""Decide whether a php-cs-fixer run actually checked anything, and refuse to call it a pass.

WHY THIS EXISTS

php-cs-fixer exits 0 when it examined zero files. Measured on 3.95.24 against this estate on
2026-09-18:

    php-cs-fixer fix --dry-run --config=<cfg> <a directory holding nothing it matches>
    Found 0 of 0 files that can be fixed in 0.000 seconds
    exit 0

Add `--quiet`, which is what a pre-push hook does, and the two lines above become no output at
all. The hook prints nothing and succeeds, and the person pushing reads that as clean. It is the
estate's catalogued failure shape: a check that cannot fail trains people to trust it.

A path that does not EXIST is loud (exit 16, and the synopsis after the error). The silent case is
a path that exists and holds nothing the finder matches, which is what a renamed directory, a
mistyped one, a package whose code moved, or a `--path-mode=intersection` that misses look like.

WHAT nebula-dev-tools#19 RECORDED, AND WHAT IS ACTUALLY TRUE

The issue, and HANDOVER-integrator.md c68072f before it, name MULTIPLE EXPLICIT PATHS as the
cause: usage text and exit 0. Re-measured on 3.95.24, that is not the mechanism. Multiple paths
are accepted and checked (`fix --dry-run --config=<cfg> code/Qoliber code/Siteation design` reads
184 files and exits 8 when they need fixing). The usage text in the original observation came from
an unreadable `--config`, which exits 16, so that run was loud rather than silent. The exit 0 is
real and reproducible, and it comes from the file count, not from the argument shape. This module
guards the mechanism that exists.

WHAT IT ASSERTS, AS EXIT CODES

    0   files were examined and none needs fixing
    1   this wrapper refused: nothing was examined, there was no count to read, a path is not
        there, or there is no php-cs-fixer to run
    8   php-cs-fixer's own: files need fixing (and 16, 32, 64 likewise, passed through)

The wrapper only ever contradicts a ZERO from php-cs-fixer, because that is the only exit code
that can lie. A non-zero code is already the truth, carries php-cs-fixer's own message with it,
and is passed through untouched: turning a 16 into a 1 would throw away which failure it was.

The refusal is deliberately the wrapper's own code rather than php-cs-fixer's, so a caller can
tell "your lint is broken" from "your code needs fixing".
"""

from __future__ import annotations

import re
import subprocess
from pathlib import Path

# `Found X of Y files` in dry-run, `Fixed X of Y files` when writing. Y is the count that matters:
# how many files php-cs-fixer opened. It is the only total php-cs-fixer reports anywhere. The
# alternatives were measured and rejected on 2026-09-18: `--format=junit` counts only the files it
# would change (1 dummy testcase when there are none), and the cache file keeps entries for files
# a later run never looked at (184 stale hashes after a run that examined 0), so both report a
# number that is not the number.
FOOTER = re.compile(r"\b(?:Found|Fixed) (\d+) of (\d+) files\b")

# Options that would hide the footer this wrapper has to read. Refused with a reason rather than
# dropped silently, because a caller who asked for quiet and got noise deserves to know why.
MUTES = {"-q", "--quiet", "--silent", "--format", "--show-progress"}

# WHY `-n` IS NOT OPTIONAL, measured on 3.95.24 and 3.95.25 on 2026-09-19.
#
# php-cs-fixer with no resolvable config OFFERS TO CREATE ONE, and the offer's default is yes:
#
#     $ php-cs-fixer fix --dry-run code < /dev/null
#     Do you want to create the config file? [yes]:
#     [OK] Configuration file `.php-cs-fixer.dist.php` created.
#     exit 0
#
# So a dry run wrote a file into the working directory and exited 0 having decided nothing, and on
# a terminal it blocks on the prompt instead. Both are unacceptable in a wrapper whose whole claim
# is that a run which read nothing cannot report a pass. With `-n` the same invocation skips the
# offer, writes nothing but its cache, and exits 8 on the violations it actually found.
#
# Found by CI on an INSTALLED layout after every local run had passed: nothing here reaches
# php-cs-fixer's config discovery while a config is lying around, which is the usual case in a
# developer checkout and never the case in a temp directory.
NO_INTERACTION = "-n"


def examined(output: str) -> int | None:
    """How many files php-cs-fixer opened, or None when it did not say."""
    match = FOOTER.search(output)
    return int(match.group(2)) if match else None


def find_binary(package_root: Path, cwd: Path) -> tuple[Path | None, list[Path]]:
    """Locate php-cs-fixer, and report every place that was looked in when it is absent.

    Installed, this package sits at `<consumer>/vendor/qoliber/nebula-dev-tools`, and the binary
    its require pulled in sits at `<consumer>/vendor/bin`. The admin puts that vendor tree under
    `dev-tools/`, so the same two shapes are tried from the working directory as well. An error
    that names what it looked at is the difference between a fix and a guess.
    """
    candidates = [
        package_root.parent.parent / "bin" / "php-cs-fixer",
        package_root / "vendor" / "bin" / "php-cs-fixer",
        cwd / "vendor" / "bin" / "php-cs-fixer",
        cwd / "dev-tools" / "vendor" / "bin" / "php-cs-fixer",
    ]
    for candidate in candidates:
        if candidate.is_file():
            return candidate, candidates
    return None, candidates


def refuse(reason: str) -> tuple[int, str]:
    return 1, f"nebula-cs-fixer refused to report a result: {reason}"


def verdict(code: int, total: int | None, paths: list[str]) -> tuple[int, str]:
    """Turn php-cs-fixer's exit code and file count into this wrapper's exit code and last line.

    The one case that changes the answer is a clean exit over nothing. Everything else php-cs-fixer
    already gets right, including its own errors, so it is passed through unchanged.
    """
    if code != 0:
        counted = f"examined {total} file(s) and " if total is not None else ""
        return code, f"php-cs-fixer {counted}exited {code}."

    if total is None:
        return refuse(
            "php-cs-fixer exited 0 and printed no file count, so there is no way to tell "
            "whether it read anything. Its output is above."
        )

    if total == 0:
        return refuse(
            f"php-cs-fixer examined 0 files under {', '.join(paths)} and exited 0. "
            "A run that read nothing is not a pass."
        )

    return 0, f"php-cs-fixer examined {total} file(s), none needing changes."


def run(argv: list[str], package_root: Path, cwd: Path) -> tuple[int, str]:
    """The whole wrapper: validate, invoke, count, decide. Returns (exit code, last line).

    php-cs-fixer's own output is streamed to stdout as it is captured, so the caller sees the
    diff and the failures exactly as they would without this wrapper.
    """
    write = "--fix" in argv
    rest = [a for a in argv if a != "--fix"]

    muted = [a for a in rest if a.split("=")[0] in MUTES]
    if muted:
        return refuse(
            f"{', '.join(muted)} would hide the file count it has to read. Drop it, or call "
            "php-cs-fixer directly and accept that a run over nothing exits 0."
        )

    paths = [a for a in rest if not a.startswith("-")]
    if not paths:
        return refuse("no path was given, so there is nothing to check.")

    missing = [p for p in paths if not (cwd / p).exists()]
    if missing:
        return refuse(
            f"{', '.join(missing)} does not exist, relative to {cwd}. php-cs-fixer names only "
            "the first of these."
        )

    binary, looked_in = find_binary(package_root, cwd)
    if binary is None:
        tried = "\n  ".join(str(path) for path in looked_in)
        return refuse(f"no php-cs-fixer binary. Looked in:\n  {tried}")

    command = [
        str(binary),
        "fix",
        "--show-progress=none",
        NO_INTERACTION,
        *([] if write else ["--dry-run"]),
        *rest,
    ]
    result = subprocess.run(command, capture_output=True, text=True, cwd=cwd)
    output = result.stdout + result.stderr
    # Flushed here because the caller writes the last line to stderr on a failure, and a piped
    # stdout is block-buffered while stderr is not: without this the verdict lands mid-output.
    print(output.rstrip(), flush=True)

    return verdict(result.returncode, examined(output), paths)
