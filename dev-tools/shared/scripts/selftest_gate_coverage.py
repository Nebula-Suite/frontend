#!/usr/bin/env python3
"""The gate-coverage report answers correctly on workflows whose coverage is known.

WHY THIS EXISTS

Same reason `selftest_pin_drift.py` gives: this reporter exists because a belief about what runs
where went unchecked, and a reporter written in response and then not itself checked is the same
mistake wearing the fix's clothes.

The cases that matter most are the quiet ones. A bare `nebula-gates` call covers everything the
pin offers, and must not report a gap. A named list covers what the runner's SUBSTRING rule
selects, not the names as written, so `manifests` covers `manifests-selftest` too and a report
that matched exactly would invent a gap in every consumer. And a name that matches no gate is
silent in the runner itself — it errors only when NO name matches — so one stale name among twelve
good ones costs a gate and announces it nowhere. That one is the reason this file exists rather
than a comment in the report.

Usage:  python3 scripts/selftest_gate_coverage.py
Exit:   0 when the report answers as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import gate_coverage  # noqa: E402

failures: list[str] = []
cases = 0

# Enough of the real table's shape for the parser, including one name that is a prefix of another,
# because that pair is what the substring rule turns into a covered gate nobody named.
TABLE = '''#!/usr/bin/env python3
GATES: dict[str, tuple[str, str, str | None]] = {
    "manifests": (
        "check_composer_manifests.py",
        "every composer.json is valid",
        None,
    ),
    "manifests-selftest": (
        "selftest_manifests.py",
        "the manifest gate answers correctly",
        None,
    ),
    "registration": (
        "check_registration.py",
        "every module is registered",
        "registration.php",
    ),
    "a11y": (
        "check_a11y.py",
        "keyboard reachability",
        "code",
    ),
}
'''


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}\n      got:  {got!r}\n      want: {want!r}")


def expect_says(what: str, said: str, phrase: str, present: bool = True) -> None:
    global cases
    cases += 1
    if (phrase in said) != present:
        wanted = "to say" if present else "not to say"
        failures.append(f"{what}: expected the report {wanted} {phrase!r}. It said:\n{said}")


def run_git(repo: Path, *args: str) -> str:
    return subprocess.run(
        ["git", "-C", str(repo), "-c", "user.email=s@t", "-c", "user.name=selftest", *args],
        capture_output=True, text=True, check=True,
    ).stdout.strip()


def tool_repo(parent: Path) -> tuple[Path, str]:
    """A nebula-dev-tools checkout whose one commit carries a known GATES table."""
    root = parent / "nebula-dev-tools"
    (root / "bin").mkdir(parents=True)
    (root / "bin" / "nebula-gates").write_text(TABLE)
    run_git(root.parent, "init", "--quiet", "-b", "main", str(root))
    run_git(root, "add", "bin/nebula-gates")
    run_git(root, "commit", "--quiet", "-m", "ADD The gates")
    return root, run_git(root, "rev-parse", "HEAD")


def consumer(parent: Path, name: str, pin: str | None, workflow: str | None) -> Path:
    path = parent / name
    (path / "dev-tools").mkdir(parents=True)
    (path / "dev-tools" / "composer.json").write_text("{}\n")
    if pin is not None:
        (path / "dev-tools" / "nebula-dev-tools.pin").write_text(f"# the pin\n{pin}\n")
    if workflow is not None:
        (path / ".github" / "workflows").mkdir(parents=True)
        (path / ".github" / "workflows" / "ci.yml").write_text(workflow)
    return path


def report(root: Path) -> tuple[int, str]:
    out = io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(out):
        code = gate_coverage.main([str(root)])
    return code, out.getvalue()


BARE = """jobs:
  gates:
    steps:
      - name: structural gates
        run: dev-tools/vendor/bin/nebula-gates
"""

NAMED = """jobs:
  gates:
    steps:
      - name: structural gates
        run: dev-tools/vendor/bin/nebula-gates manifests
"""

FOLDED = """jobs:
  gates:
    steps:
      # A comment naming registration must not count as naming it.
      - name: structural gates
        run: >
          dev-tools/vendor/bin/nebula-gates
          manifests
          a11y
"""

STALE_NAME = """jobs:
  gates:
    steps:
      - name: structural gates
        run: dev-tools/vendor/bin/nebula-gates manifests css-classes
"""

NOTHING = """jobs:
  build:
    steps:
      - name: build
        run: npm run build
"""


def main() -> int:
    with tempfile.TemporaryDirectory() as temporary:
        estate = Path(temporary)
        root, sha = tool_repo(estate)

        consumer(estate, "bare-consumer", sha, BARE)
        consumer(estate, "named-consumer", sha, NAMED)
        consumer(estate, "folded-consumer", sha, FOLDED)
        consumer(estate, "stale-name-consumer", sha, STALE_NAME)
        consumer(estate, "no-gates-consumer", sha, NOTHING)
        consumer(estate, "unknown-pin-consumer", "0" * 40, BARE)

        code, said = report(root)
        expect("the report could look", code, 0)

        bare = said.split("bare-consumer:")[1].split("\n\n")[0]
        expect_says("a bare call is reported as covering every gate", bare,
                    "every gate the runner has")
        expect_says("and reports 4 of 4", bare, "4 of 4 gate(s)")
        expect_says("and reports no gap", bare, "never invoked here", present=False)

        named = said.split("named-consumer:")[1].split("\n\n")[0]
        expect_says("a name covers what the runner's substring rule selects", named,
                    "2 of 4 gate(s)")
        expect_says("and the gates nobody named are listed", named,
                    "never invoked here (2): registration, a11y")

        folded = said.split("folded-consumer:")[1].split("\n\n")[0]
        expect_says("a folded run: > invocation is read to its last line", folded,
                    "3 of 4 gate(s)")
        expect_says("and a gate named only in a comment is not counted as named", folded,
                    "never invoked here (1): registration")

        stale = said.split("stale-name-consumer:")[1].split("\n\n")[0]
        expect_says("a name that matches no gate at the pin is reported", stale,
                    "names css-classes, which no gate at its pin")
        expect_says("and the report says why that is silent in the runner", stale,
                    "ignores an unmatched name when others match")

        none = said.split("no-gates-consumer:")[1].split("\n\n")[0]
        expect_says("a consumer whose workflows call no gate is reported as running none", none,
                    "no workflow calls nebula-gates")

        unknown = said.split("unknown-pin-consumer:")[1].split("\n\n")[0]
        expect_says("a pin this checkout cannot read is reported rather than guessed at", unknown,
                    "which this checkout cannot read")

        expect_says("the summary refuses the word covered", said,
                    "it answers INVOKED, not covered")

        # No consumer on disk is the CI case, and it must say so rather than report full coverage.
        with tempfile.TemporaryDirectory() as lonely:
            alone, _ = tool_repo(Path(lonely))
            code, said = report(alone)
            expect("a lone checkout could still look", code, 0)
            expect_says("and says coverage could not be compared", said,
                        "skip: no consumer is on disk")

    print(f"gate coverage: {cases} case(s), {len(failures)} wrong.")
    for failure in failures:
        print(f"  FAIL  {failure}")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
