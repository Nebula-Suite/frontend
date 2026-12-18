#!/usr/bin/env python3
"""The php-cs-fixer wrapper answers correctly on runs whose answer is known.

WHY THIS EXISTS

The wrapper's entire job is to turn one specific green into a red: php-cs-fixer examining zero
files and exiting 0. A guard against a silent pass that is itself never exercised is the same
defect one layer up, and this estate has shipped that layer twice.

So every case here is a php-cs-fixer run whose outcome is decided in advance, driven through a
STUB binary that prints a chosen footer and exits with a chosen code. A stub rather than the real
fixer on purpose: the real one is a floating dependency, its wording and its file counts change
with it, and a selftest pinned to the version installed today fails the day someone upgrades,
which teaches people to edit the expectation. What is pinned here is the wrapper's reading of the
footer, which is the part this repository owns.

The measurements that justify the guard are in scripts/cs_fixer_runner.py, taken against
php-cs-fixer 3.95.24 on 2026-09-18. They are recorded there rather than asserted here for the
same reason.

WHY THE END-TO-END CASES CARRY THEIR OWN PACKAGE ROOT

Because they did not, and the suite passed everywhere it was run and failed the moment it ran from
an INSTALLED layout (Nebula-Admin#308's CI, 2026-09-19). `find_binary` looks first beside the
package, at `<package>/../../bin/php-cs-fixer`, which is `vendor/bin` when this package is
installed under `vendor/qoliber/nebula-dev-tools`. In a developer clone nothing is there and the
stub two candidates later won; in an install the REAL php-cs-fixer is there, so five cases silently
exercised the real binary against a fixture directory and got real answers to a question nobody
asked.

So each case now passes a package root it built itself, with nothing resolvable above it, and the
candidate ORDER is asserted on purpose below rather than inherited from whatever the filesystem
happens to hold. A test whose result depends on where it is installed is not a known-answer test.

Usage:  python3 scripts/selftest_cs_fixer.py
Exit:   0 when the wrapper answers as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import cs_fixer_runner as wrapper  # noqa: E402

PACKAGE_ROOT = Path(__file__).resolve().parent.parent

failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def expect_refusal(name: str, result: tuple[int, str], phrase: str) -> None:
    code, last = result
    if code != 1 or phrase not in last:
        failures.append(f"  {name}: expected exit 1 saying {phrase!r}, got {code} {last!r}")


def quietly(call):
    """Run one end-to-end case without the stub's own footer landing in this test's output."""
    with contextlib.redirect_stdout(io.StringIO()):
        return call()


def stub(directory: Path, footer: str, code: int, record: Path | None = None) -> Path:
    """A fake php-cs-fixer at `<cwd>/vendor/bin`, the third candidate `find_binary` tries."""
    binary = directory / "vendor" / "bin" / "php-cs-fixer"
    binary.parent.mkdir(parents=True, exist_ok=True)
    keep = f'printf \'%s\\n\' "$@" > {record}\n' if record else ""
    binary.write_text(f"#!/bin/sh\n{keep}printf '%s\\n' '{footer}'\nexit {code}\n")
    binary.chmod(0o755)
    return binary


def sealed_package_root(directory: Path) -> Path:
    """A package root with no binary resolvable beside or beneath it.

    Nested two deep so `find_binary`'s first candidate, `<package>/../../bin`, lands inside the
    fixture and is absent. Without this the real php-cs-fixer of an installed layout wins and the
    case measures the environment instead of the wrapper.
    """
    root = directory / "sealed" / "vendor" / "qoliber" / "nebula-dev-tools"
    root.mkdir(parents=True, exist_ok=True)
    return root


# ---------------------------------------------------------------------------
# reading the footer, which is the only total php-cs-fixer reports
# ---------------------------------------------------------------------------

FOOTERS: list[tuple[str, str, int | None]] = [
    (
        "a dry run that read 184 files",
        "Found 31 of 184 files that can be fixed in 0.394 seconds, 264.00 MB memory used",
        184,
    ),
    (
        "a writing run that read 1 file",
        "Fixed 1 of 1 files in 0.006 seconds, 16.00 MB memory used",
        1,
    ),
    (
        # THE PIN, nebula-dev-tools#19: the exact line the silent no-op prints, and with
        # --quiet it prints nothing at all and still exits 0.
        "the no-op: a run that read nothing",
        "Found 0 of 0 files that can be fixed in 0.000 seconds, 18.00 MB memory used",
        0,
    ),
    (
        "output with no footer at all",
        'In ConfigurationResolver.php line 614:\n  Cannot read config file "../nope.php".',
        None,
    ),
]

for name, output, total in FOOTERS:
    expect(name, wrapper.examined(output), total)


# ---------------------------------------------------------------------------
# the verdict: which of those is a pass
# ---------------------------------------------------------------------------

expect("a clean run over 184 files passes", wrapper.verdict(0, 184, ["code"])[0], 0)
expect("a dirty run over 184 files keeps php-cs-fixer's code", wrapper.verdict(8, 184, ["code"])[0], 8)
expect("a config error keeps php-cs-fixer's code", wrapper.verdict(16, 12, ["code"])[0], 16)
expect_refusal(
    "exit 0 over 0 files is refused, not passed",
    wrapper.verdict(0, 0, ["code", "design"]),
    "examined 0 files",
)
expect_refusal(
    "exit 0 with no footer is refused rather than assumed clean",
    wrapper.verdict(0, None, ["code"]),
    "no file count",
)
# The wrapper contradicts a zero and nothing else. A non-zero code already carries php-cs-fixer's
# own message, and replacing it with the wrapper's 1 would lose which failure it was: 16 is an
# unreadable config, 32 is a fixer that threw. Both were being flattened until this pair was
# written, which is the whole reason they are here.
expect("exit 16 over 0 files stays 16", wrapper.verdict(16, 0, ["code"])[0], 16)
expect("exit 16 with no footer stays 16", wrapper.verdict(16, None, ["code"])[0], 16)


# ---------------------------------------------------------------------------
# end to end, through the stub: the plumbing, not php-cs-fixer
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    stub(root, "Found 0 of 0 files that can be fixed in 0.000 seconds", 0)
    expect_refusal(
        "end to end, a run over nothing fails",
        quietly(lambda: wrapper.run(["--config=cfg.php", "code"], sealed_package_root(root), root)),
        "A run that read nothing is not a pass.",
    )

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    stub(root, "Found 0 of 12 files that can be fixed in 0.010 seconds", 0)
    expect("end to end, a clean run over 12 files passes", quietly(lambda: wrapper.run(["code"], sealed_package_root(root), root))[0], 0)

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    stub(root, "Found 3 of 12 files that can be fixed in 0.010 seconds", 8)
    expect("end to end, a dirty run exits 8", quietly(lambda: wrapper.run(["code"], sealed_package_root(root), root))[0], 8)

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    stub(root, "Found 0 of 12 files", 0)
    expect_refusal(
        "--quiet is refused with its reason, since it hides the count",
        wrapper.run(["--quiet", "code"], sealed_package_root(root), root),
        "hide the file count",
    )
    expect_refusal(
        "--format is refused for the same reason",
        wrapper.run(["--format=junit", "code"], sealed_package_root(root), root),
        "hide the file count",
    )

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    stub(root, "Found 0 of 12 files", 0)
    # php-cs-fixer names only the first unreadable path and exits 16. The wrapper names all of
    # them and never starts, because the usual cause is one renamed directory in a list of five.
    expect_refusal(
        "a path that is not there is named before anything runs",
        wrapper.run(["code", "design"], sealed_package_root(root), root),
        "code, design does not exist",
    )
    expect_refusal("no path at all is refused", wrapper.run(["--config=cfg.php"], sealed_package_root(root), root), "no path was given")

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    result = wrapper.run(["code"], sealed_package_root(root), root)
    expect_refusal("no binary is refused, naming where it looked", result, "no php-cs-fixer binary")
    expect("the refusal lists every candidate path", result[1].count("php-cs-fixer\n") >= 2, True)


# ---------------------------------------------------------------------------
# where the binary is looked for, in what order
#
# UNTESTED UNTIL 2026-09-19, and its first candidate is what made five cases above measure the
# environment instead of the wrapper. An order is exactly the kind of thing that reads as obvious
# and is wrong in one layout out of two.
# ---------------------------------------------------------------------------

# Four DISTINCT paths, which takes a layout where the package does not live under the working
# directory's vendor. In an installed layout the first and third coincide, which is asserted
# separately below and is the whole of Nebula-Admin#308's red.
CANDIDATES = [
    ("beside the package", lambda pkg, cwd: pkg.parent.parent / "bin"),
    ("under the package's own vendor, for a standalone clone", lambda pkg, cwd: pkg / "vendor" / "bin"),
    ("under the working directory's vendor", lambda pkg, cwd: cwd / "vendor" / "bin"),
    ("under the admin's dev-tools harness", lambda pkg, cwd: cwd / "dev-tools" / "vendor" / "bin"),
]

with tempfile.TemporaryDirectory() as tmp:
    cwd = Path(tmp) / "consumer"
    pkg = Path(tmp) / "elsewhere" / "packages" / "nebula-dev-tools"
    cwd.mkdir(parents=True)
    pkg.mkdir(parents=True)

    expect("with nothing planted, no binary is found", wrapper.find_binary(pkg, cwd)[0], None)
    expect(
        "and every candidate is reported, so the error names what it looked at",
        len(wrapper.find_binary(pkg, cwd)[1]),
        len(CANDIDATES),
    )

    # Planted last-candidate-first, so each new plant has to WIN over the ones already there.
    # That asserts the order, rather than only that each path is reachable.
    for name, where in reversed(CANDIDATES):
        directory = where(pkg, cwd)
        directory.mkdir(parents=True, exist_ok=True)
        binary = directory / "php-cs-fixer"
        binary.write_text("#!/bin/sh\nexit 0\n")
        binary.chmod(0o755)
        expect(f"a binary {name} wins", wrapper.find_binary(pkg, cwd)[0], binary)

with tempfile.TemporaryDirectory() as tmp:
    # THE PIN for Nebula-Admin#308's red. Installed, the package sits at
    # `<consumer>/vendor/qoliber/nebula-dev-tools`, so "beside the package" IS `vendor/bin`, where
    # composer has just put the real php-cs-fixer. Any case that means to exercise a stub under
    # the working directory has to seal the package root, or it measures the environment.
    cwd = Path(tmp) / "consumer"
    pkg = cwd / "vendor" / "qoliber" / "nebula-dev-tools"
    pkg.mkdir(parents=True)
    real = cwd / "vendor" / "bin" / "php-cs-fixer"
    real.parent.mkdir(parents=True)
    real.write_text("#!/bin/sh\nexit 0\n")
    real.chmod(0o755)

    expect("installed, the first candidate is vendor/bin", wrapper.find_binary(pkg, cwd)[0], real)
    expect(
        "installed, the first and third candidates are the same path",
        wrapper.find_binary(pkg, cwd)[1][0],
        wrapper.find_binary(pkg, cwd)[1][2],
    )
    expect(
        "a sealed package root resolves to nothing even with that binary present",
        wrapper.find_binary(sealed_package_root(Path(tmp)), Path(tmp) / "empty")[0],
        None,
    )


# ---------------------------------------------------------------------------
# what is actually handed to php-cs-fixer
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    argv = root / "argv.txt"
    stub(root, "Found 0 of 3 files", 0, record=argv)
    quietly(lambda: wrapper.run(["--config=cfg.php", "code"], sealed_package_root(root), root))
    handed = argv.read_text().split()

    # `-n` is load-bearing, not tidiness: without it php-cs-fixer offers to create a config, the
    # offer defaults to yes, and a DRY RUN writes .php-cs-fixer.dist.php and exits 0 having
    # decided nothing. Measured on 3.95.24 and on CI's 3.95.25; see the runner's header.
    expect("php-cs-fixer is run non-interactively", "-n" in handed, True)
    expect("a dry run says so", "--dry-run" in handed, True)
    expect("the caller's arguments are passed through", "--config=cfg.php" in handed, True)
    expect("the progress bar is off, since the footer is the point", "--show-progress=none" in handed, True)

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    (root / "code").mkdir()
    argv = root / "argv.txt"
    stub(root, "Fixed 0 of 3 files", 0, record=argv)
    quietly(lambda: wrapper.run(["--fix", "code"], sealed_package_root(root), root))
    handed = argv.read_text().split()
    expect("--fix drops --dry-run", "--dry-run" in handed, False)
    expect("--fix is not passed through to php-cs-fixer", "--fix" in handed, False)
    expect("and it is still non-interactive", "-n" in handed, True)


if failures:
    print("cs-fixer selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print(f"cs-fixer selftest: {len(FOOTERS) + 17 + 2 + len(CANDIDATES) + 3 + 7} known-answer case(s) agree with the wrapper.")
sys.exit(0)
