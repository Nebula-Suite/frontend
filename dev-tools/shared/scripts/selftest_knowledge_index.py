#!/usr/bin/env python3
"""The index generator reproduces a curated index, and refuses rather than dropping curation.

WHY THIS EXISTS

The whole risk in generating an index is that it succeeds while emitting less than it replaced.
nebula-dev-tools#16 was open for a week on exactly that: the obvious generator drops 79 curated
one-line hooks and 36 hand-shortened labels and still exits 0. So every case here is a bundle
whose rendered index is known in advance, and half of them are bundles that must FAIL.

The refusals matter more than the successes. A missing `description` has to stop the run, because
the fallback anyone would reach for is the title, and a title is what the hook exists not to be.

Usage:  python3 scripts/selftest_knowledge_index.py
Exit:   0 when the generator answers as documented, 1 otherwise.
"""

from __future__ import annotations

import io
import contextlib
import os
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import build_knowledge_index as gen  # noqa: E402

failures: list[str] = []


def expect(name: str, actual: object, expected: object) -> None:
    if actual != expected:
        failures.append(f"  {name}: expected {expected!r}, got {actual!r}")


def doc(kind: str, title: str, order: int, description: str | None = "a hook", label: str | None = None) -> str:
    lines = ["---", f"type: {kind}", f"title: {title}", f"order: {order}"]
    if description is not None:
        lines.append(f"description: {gen.quote(description)}")
    if label is not None:
        lines.append(f"label: {gen.quote(label)}")
    return "\n".join(lines + ["---", "", "body", ""])


PREAMBLE = """---
type: index
title: Bundle
---

Some preamble that must survive byte for byte.

## Subsystems — how it works
<!-- nebula-index: subsystem -->
- [whatever was here before](subsystems/gone.md) — stale
<!-- /nebula-index -->

Prose between sections, also untouched.

## Decisions — why
<!-- nebula-index: decision -->
<!-- /nebula-index -->
"""


def build(files: dict[str, str]) -> Path:
    root = Path(tempfile.mkdtemp()) / "knowledge"
    for rel, content in files.items():
        path = root / rel
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(content)
    return root


def run(bundle: Path, *args: str) -> tuple[int, str]:
    out = io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(out):
        code = gen.main([str(bundle), *args])
    return code, out.getvalue()


# ---------------------------------------------------------------------------
# the curated index, reproduced
# ---------------------------------------------------------------------------

bundle = build({
    "index.md": PREAMBLE,
    # order is reading order, not alphabetical: `zebra` first is the point.
    "subsystems/zebra.md": doc("subsystem", "Zebra", 10, "the first one by reading order"),
    "subsystems/alpha.md": doc("subsystem", "Alpha the long title", 20, "the second", label="Alpha"),
    "decisions/only.md": doc("decision", "Only decision", 10, "a decision's hook"),
})
code, said = run(bundle)
text = (bundle / "index.md").read_text()

expect("a renderable bundle exits 0", code, 0)
expect(
    "entries render in `order`, not alphabetically",
    [l for l in text.splitlines() if l.startswith("- [")],
    [
        "- [Zebra](subsystems/zebra.md) — the first one by reading order",
        "- [Alpha](subsystems/alpha.md) — the second",
        "- [Only decision](decisions/only.md) — a decision's hook",
    ],
)
expect("the preamble survives", "Some preamble that must survive byte for byte." in text, True)
expect("prose between sections survives", "Prose between sections, also untouched." in text, True)
expect("the stale entry is gone", "subsystems/gone.md" not in text, True)
expect("the markers survive", text.count("<!-- /nebula-index -->"), 2)

# Idempotent, which is what makes `--check` meaningful.
again, _ = run(bundle)
expect("a second run changes nothing", (again, (bundle / "index.md").read_text()), (0, text))
expect("--check passes on a generated index", run(bundle, "--check")[0], 0)


# ---------------------------------------------------------------------------
# the refusals: every one of these would otherwise be a silent loss
# ---------------------------------------------------------------------------

REFUSALS: list[tuple[str, dict[str, str], str]] = [
    (
        # THE PIN, nebula-dev-tools#16: the generator everyone would write first drops the hook
        # and exits 0. 79 of Nebula-Admin's 88 entries carry one.
        "a doc with no description",
        {"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10, description=None),
         "decisions/only.md": doc("decision", "D", 10)},
        "no `description`",
    ),
    (
        "a doc with no order",
        {"index.md": PREAMBLE,
         "subsystems/a.md": "---\ntype: subsystem\ntitle: A\ndescription: \"h\"\n---\n",
         "decisions/only.md": doc("decision", "D", 10)},
        "`order` is None",
    ),
    (
        "a doc with a non-numeric order",
        {"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10).replace("order: 10", "order: first"),
         "decisions/only.md": doc("decision", "D", 10)},
        "`order` is 'first'",
    ),
    (
        "a doc with no type",
        {"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10).replace("type: subsystem\n", ""),
         "decisions/only.md": doc("decision", "D", 10)},
        "belongs in no section",
    ),
    (
        # A fifth type arriving must not vanish. This is the failure mode of a mapping held
        # anywhere other than in the file being generated.
        "a type no region lists",
        {"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10),
         "decisions/only.md": doc("decision", "D", 10),
         "glossary/new.md": doc("glossary", "G", 10)},
        "would not appear at all",
    ),
    (
        "a region no doc fills",
        {"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10)},
        "that region would empty",
    ),
    (
        # One region, no close marker at all, so nothing can bound it. Isolated from the
        # multi-region case on purpose: dropping one close marker of two makes the NEXT
        # region's open line fall inside the first, which is a different error.
        "a region that is never closed",
        {"index.md": "---\ntype: index\n---\n\n## Subsystems\n<!-- nebula-index: subsystem -->\n",
         "subsystems/a.md": doc("subsystem", "A", 10)},
        "never closed",
    ),
    (
        "one close marker missing among two regions",
        {"index.md": PREAMBLE.replace("<!-- /nebula-index -->\n\nProse", "\nProse"),
         "subsystems/a.md": doc("subsystem", "A", 10), "decisions/only.md": doc("decision", "D", 10)},
        "would not appear at all",
    ),
]

for name, files, phrase in REFUSALS:
    bundle = build(files)
    before = (bundle / "index.md").read_text()
    code, said = run(bundle)
    if code != 1 or phrase not in said:
        failures.append(f"  {name}: expected exit 1 saying {phrase!r}, got {code} {said.strip()[:160]!r}")
    if (bundle / "index.md").read_text() != before:
        failures.append(f"  {name}: refused and wrote anyway, which is worse than either")


# ---------------------------------------------------------------------------
# a bundle with no markers is not silently left alone
# ---------------------------------------------------------------------------

bundle = build({"index.md": "---\ntype: index\n---\n\n## Subsystems\n- [A](subsystems/a.md) — h\n",
                "subsystems/a.md": doc("subsystem", "A", 10)})
code, said = run(bundle)
expect("an unmarked index refuses rather than passing", code, 1)
expect("and says what to add", "nebula-index" in said, True)


# ---------------------------------------------------------------------------
# one bad page costs one line, not the index (nebula-dev-tools#43)
# ---------------------------------------------------------------------------
#
# Every REFUSALS case above still refuses, because each puts ONE doc in the affected section, so
# the region empties and emptying stays fatal. That is why these cases exist separately: each one
# gives the broken page a healthy sibling, which is the situation that blocked two changes in one
# day. Without the sibling none of this is reachable.

GOOD_SIBLING = {"subsystems/keep.md": doc("subsystem", "Keep", 10, "survives a broken neighbour"),
                "decisions/only.md": doc("decision", "D", 10)}

DEGRADES: list[tuple[str, str, str]] = [
    ("no description", doc("subsystem", "A", 20, description=None), "no `description`"),
    ("no order", "---\ntype: subsystem\ntitle: A\ndescription: \"h\"\n---\n", "`order` is None"),
    ("a non-numeric order", doc("subsystem", "A", 20).replace("order: 20", "order: first"),
     "`order` is 'first'"),
    ("no type at all", doc("subsystem", "A", 20).replace("type: subsystem\n", ""),
     "belongs in no section"),
]

for name, broken, phrase in DEGRADES:
    bundle = build({"index.md": PREAMBLE, "subsystems/broken.md": broken, **GOOD_SIBLING})
    code, said = run(bundle)
    text = (bundle / "index.md").read_text()
    entries = [l for l in text.splitlines() if l.startswith("- [")]
    expect(f"{name}: still fails", code, 1)
    expect(f"{name}: names the page", "subsystems/broken.md" in said, True)
    expect(f"{name}: says why", phrase in said, True)
    expect(f"{name}: says the rest was still listed", "Everything else is listed" in said, True)
    expect(f"{name}: the healthy siblings are listed", entries, [
        "- [Keep](subsystems/keep.md) — survives a broken neighbour",
        "- [D](decisions/only.md) — a hook",
    ])
    expect(f"{name}: the broken page has no line", "subsystems/broken.md" in text, False)
    expect(f"{name}: the preamble still survives", "must survive byte for byte." in text, True)

# The boundary. A section whose every page is broken would render empty, and an empty region is a
# whole heading silently losing its list, which is the loss this generator exists to prevent. So
# emptying stays fatal however it empties, and nothing is written.
bundle = build({"index.md": PREAMBLE, "subsystems/a.md": doc("subsystem", "A", 10, description=None),
                "subsystems/b.md": doc("subsystem", "B", 20, description=None),
                "decisions/only.md": doc("decision", "D", 10)})
before = (bundle / "index.md").read_text()
code, said = run(bundle)
expect("a section broken to empty refuses", code, 1)
expect("and says the region would empty", "would empty" in said, True)
expect("and writes nothing", (bundle / "index.md").read_text(), before)
expect("and still names both pages", said.count("no `description`"), 2)

# A fatal reached before the per-page scan still reports the pages it did see. The untyped page is
# recorded where it is found rather than after the region loop, which returns early.
bundle = build({"index.md": PREAMBLE,
                "subsystems/a.md": doc("subsystem", "A", 10).replace("type: subsystem\n", ""),
                "decisions/only.md": doc("decision", "D", 10)})
code, said = run(bundle)
expect("a fatal still names the untyped page", "belongs in no section" in said, True)

# `label` alone is enough, because `entry()` falls back to `title` rather than requiring it. The
# guard used to test `title` while its message named both.
bundle = build({"index.md": PREAMBLE,
                "subsystems/a.md": "---\ntype: subsystem\nlabel: \"Just a label\"\n"
                                   "order: 10\ndescription: \"h\"\n---\n",
                "decisions/only.md": doc("decision", "D", 10)})
code, _ = run(bundle)
expect("a page with a label and no title renders", code, 0)
expect("using the label", "- [Just a label](subsystems/a.md) — h" in (bundle / "index.md").read_text(), True)

# --check must not write, and must still name the page rather than only diffing.
bundle = build({"index.md": PREAMBLE, "subsystems/broken.md": doc("subsystem", "A", 20, description=None),
                **GOOD_SIBLING})
before = (bundle / "index.md").read_text()
code, said = run(bundle, "--check")
expect("--check with a broken page fails", code, 1)
expect("--check names the page", "subsystems/broken.md" in said, True)
expect("--check writes nothing", (bundle / "index.md").read_text(), before)

# The message points at somebody who can fix the page. Needs a real repository, so it reports
# itself as skipped rather than silently passing when git is unavailable.
git_case = "skipped (no git)"
bundle = build({"index.md": PREAMBLE, "subsystems/broken.md": doc("subsystem", "A", 20, description=None),
                **GOOD_SIBLING})
env = {**os.environ, "GIT_AUTHOR_NAME": "Page Author", "GIT_AUTHOR_EMAIL": "a@b.c",
       "GIT_COMMITTER_NAME": "Page Author", "GIT_COMMITTER_EMAIL": "a@b.c"}
try:
    for cmd in (["git", "init", "-q"], ["git", "add", "-A"],
                ["git", "commit", "-qm", "seed", "--no-gpg-sign"]):
        subprocess.run(cmd, cwd=bundle, env=env, check=True, capture_output=True, timeout=20)
except (OSError, subprocess.SubprocessError):
    pass
else:
    git_case = "ran"
    _, said = run(bundle)
    expect("the message names who last touched the page", "Page Author" in said, True)

# A bundle that is not a repository must still report, not crash. This is the path that would turn
# an error message into a stack trace.
bundle = build({"index.md": PREAMBLE, "subsystems/broken.md": doc("subsystem", "A", 20, description=None),
                **GOOD_SIBLING})
code, said = run(bundle)
expect("a non-repository still reports", (code, "no `description`" in said), (1, True))
expect("and carries no annotation", "last touched in" in said, False)


# ---------------------------------------------------------------------------
# quoting, which is what lets a hook carry a colon
# ---------------------------------------------------------------------------

HOSTILE = 'the four places: field types, `no_extra` and a "quoted" clause, back\\slash'
bundle = build({
    "index.md": PREAMBLE,
    "subsystems/a.md": doc("subsystem", "A", 10, HOSTILE),
    "decisions/only.md": doc("decision", "D", 10),
})
code, _ = run(bundle)
expect("a hostile description renders verbatim", code, 0)
expect(
    "a colon, a quote and a backslash survive the round trip",
    f"- [A](subsystems/a.md) — {HOSTILE}" in (bundle / "index.md").read_text(),
    True,
)

# The round trip above passes with no quoting at all, because the hand parser splits on the FIRST
# colon and hands back the rest. Proved by mutation: removing `quote()` leaves it green. So the
# property quoting actually carries is that the front matter stays valid YAML for every OTHER
# reader, and that has to be asserted on the encoding itself.
written = (bundle / "subsystems/a.md").read_text()
line = next(l for l in written.splitlines() if l.startswith("description:"))
expect("a description is written quoted", line.startswith('description: "') and line.endswith('"'), True)
expect("both inner quotes are escaped", line.count('\\"'), 2)
expect("a backslash is escaped", '\\\\' in line, True)
expect("nothing else is escaped", gen.unquote(line.partition(":")[2].strip()), HOSTILE)

try:
    import yaml  # noqa: F401  (stdlib-free elsewhere; this case reports itself when absent)
except ImportError:
    yaml = None

if yaml is not None:
    loaded = yaml.safe_load(written.split("---")[1])
    expect("real YAML reads the description back exactly", loaded.get("description"), HOSTILE)


if failures:
    print("knowledge-index selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

strict = "with PyYAML" if yaml is not None else "WITHOUT PyYAML, so the YAML-validity case did not run"
print(f"knowledge-index selftest: {8 + len(REFUSALS) * 2 + len(DEGRADES) * 7 + 21} known-answer "
      f"case(s) agree with the generator ({strict}; owning-commit case {git_case}).")
sys.exit(0)
