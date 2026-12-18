#!/usr/bin/env python3
"""The pin-drift report answers correctly on checkouts whose drift is known.

WHY THIS EXISTS

This script was written because a belief about where tooling was running went unchecked for a
night. A reporter written in response to that, and then not itself checked, would be the same
mistake wearing the fix's clothes.

So every case here is a git history built on purpose, with the distance and the waiting titles
known before the report runs. The states that are not "N behind" matter as much: a pin naming a
commit this checkout has never seen, a pin on a branch that is not the release line, and a consumer
with no pin at all, which is what every consumer used to be and is the state the estate mistakenly
believed it was still in.

Usage:  python3 scripts/selftest_pin_drift.py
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

import pin_drift  # noqa: E402

failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def expect_says(name: str, said: str, phrase: str) -> None:
    if phrase not in said:
        failures.append(f"  {name}: expected the report to say {phrase!r}. It said:\n{said}")


def run_git(repo: Path, *args: str) -> str:
    return subprocess.run(
        ["git", "-C", str(repo), "-c", "user.email=s@t", "-c", "user.name=selftest", *args],
        capture_output=True, text=True, check=True,
    ).stdout.strip()


def tool_repo(parent: Path, subjects: list[str]) -> tuple[Path, list[str]]:
    """A nebula-dev-tools checkout with one commit per subject, oldest first. Returns its SHAs."""
    root = parent / "nebula-dev-tools"
    (root / "bin").mkdir(parents=True)
    (root / "bin" / "nebula-gates").write_text("#!/usr/bin/env python3\n")
    run_git(root.parent, "init", "--quiet", "-b", "main", str(root))
    shas = []
    for subject in subjects:
        run_git(root, "commit", "--quiet", "--allow-empty", "-m", subject)
        shas.append(run_git(root, "rev-parse", "HEAD"))
    return root, shas


def consumer(parent: Path, name: str, pin: str | None, harness: bool = True) -> Path:
    path = parent / name
    (path / "dev-tools").mkdir(parents=True)
    if harness:
        (path / "dev-tools" / "composer.json").write_text("{}\n")
    if pin is not None:
        (path / "dev-tools" / "nebula-dev-tools.pin").write_text(pin)
    return path


def report(root: Path) -> tuple[int, str]:
    out = io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(out):
        code = pin_drift.main([str(root)])
    return code, out.getvalue()


# ---------------------------------------------------------------------------
# distance, and the titles under it
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, shas = tool_repo(parent, ["oldest (#1)", "middle (#2)", "newer (#3)", "newest (#4)"])
    consumer(parent, "Consumer-Behind", shas[0])
    consumer(parent, "Consumer-Current", shas[-1])

    code, said = report(root)
    expect("a readable estate exits 0", code, 0)
    expect_says("the stale consumer's distance is named", said, "3 commit(s) behind main")
    for subject in ("newest (#4)", "newer (#3)", "middle (#2)"):
        expect_says(f"{subject} is listed as waiting", said, subject)
    expect_says("the pin's own commit is not listed as waiting", said, "pinned to")
    expect("the pinned commit is not in the waiting list",
           said.count("oldest (#1)"), 1)   # once, on the `pinned to` line only
    expect_says("a current consumer says so", said, "up to date with the release line")
    expect_says("the summary counts only those behind", said, "2 consumer(s) on disk, 1 behind main")

    # The count and the titles must describe the same range, or nobody reconciles them.
    behind_line = next(l for l in said.splitlines() if "commit(s) behind" in l)
    listed = sum(1 for l in said.splitlines() if l.startswith("    ") and "(#" in l)
    expect("the count matches the number of titles listed", behind_line.split()[0], str(listed))


# ---------------------------------------------------------------------------
# the states that are not a distance
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, shas = tool_repo(parent, ["first (#1)", "second (#2)"])
    consumer(parent, "Consumer-Floating", None)
    code, said = report(root)
    expect_says(
        "a consumer with no pin is named as floating, not skipped",
        said, "no pin file, so its CI resolves dev-main HEAD on every run",
    )
    expect("a floating consumer counts as on disk", "1 consumer(s) on disk, 0 behind" in said, True)

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, shas = tool_repo(parent, ["first (#1)"])
    consumer(parent, "Consumer-Unknown", "deadbeefdeadbeefdeadbeefdeadbeefdeadbeef")
    expect_says("a pin this checkout has never seen says so", report(root)[1], "not a commit in this checkout")

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, shas = tool_repo(parent, ["first (#1)", "second (#2)"])
    run_git(root, "checkout", "--quiet", "-b", "sidebranch", shas[0])
    run_git(root, "commit", "--quiet", "--allow-empty", "-m", "off the line")
    off = run_git(root, "rev-parse", "HEAD")
    run_git(root, "checkout", "--quiet", "main")
    consumer(parent, "Consumer-Offline", off)
    expect_says("a pin off the release line says so", report(root)[1], "NOT an ancestor of main")

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, _ = tool_repo(parent, ["only (#1)"])
    code, said = report(root)
    expect("no consumer on disk still exits 0", code, 0)
    expect_says("and says the question could not be asked", said, "skip: no consumer is on disk")


# ---------------------------------------------------------------------------
# the pin file is read the way the workflows read it
# ---------------------------------------------------------------------------

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, shas = tool_repo(parent, ["first (#1)", "second (#2)"])
    consumer(parent, "Consumer-Commented", f"# a comment\n#\n\n   \n{shas[0]}\n# trailing note\n")
    expect_says("comments and blank lines are skipped", report(root)[1], "1 commit(s) behind main")

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp) / "not-a-checkout"
    root.mkdir()
    expect("a directory that is not a git checkout exits 1", report(root)[0], 1)

with tempfile.TemporaryDirectory() as tmp:
    parent = Path(tmp)
    root, _ = tool_repo(parent, ["only (#1)"])
    (root / "bin" / "nebula-gates").unlink()
    code, said = report(root)
    expect("a git checkout of something else exits 1", code, 1)
    expect_says("and says what it wanted", said, "not a nebula-dev-tools checkout")


if failures:
    print("pin-drift selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print("pin-drift selftest: 19 known-answer case(s) agree with the report.")
sys.exit(0)
