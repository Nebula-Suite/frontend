#!/usr/bin/env python3
"""The form-labels scanner answers correctly on markup whose answer is known.

WHY THIS EXISTS

The scanner read a tag as `<select[^>]*>`, so the first `>` ended it wherever that `>` stood.
Alpine puts one inside attribute values routinely: `x-show="options.length > 1"`, `@click="() =>
open = true"`. Everything after it, `aria-label` included, was never seen, and a correctly labelled
control failed the gate (nebula-dev-tools#57). The template was rewritten to `!== 1` to get past
it, which is the gate teaching authors to write around it.

Each case below states how many unnamed controls and orphan labels the markup holds. The cases with
a `>` ahead of the name are the ones the old scanner got wrong; the rest pin the behaviour the fix
must not move.

Usage:  python3 scripts/selftest_form_labels.py
Exit:   0 when every case answers as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import check_form_labels as form_labels  # noqa: E402

# (name, markup, expected unnamed controls, expected orphan labels)
CASES: list[tuple[str, str, int, int]] = [
    ('a control with no name at all', '<input type="text">', 1, 0),
    ('aria-label names it', '<input type="text" aria-label="Qty">', 0, 0),
    ('an id names it', '<input type="text" id="qty">', 0, 0),
    ('a hidden input needs no name', '<input type="hidden" name="k">', 0, 0),
    ('wrapped in its own label', '<label>Qty <input type="text"></label>', 0, 0),
    ('a label pointing at nothing', '<label>Qty</label>', 0, 1),
    # The #57 shapes: a `>` inside a quoted value, ahead of the attribute that names the control.
    ('a > comparison before aria-label',
     '<select x-show="visibleOptions.length > 1" aria-label="Move to option"></select>', 0, 0),
    ('an arrow function before aria-label',
     '<input type="text" @click="() => open = true" aria-label="Search">', 0, 0),
    ('an arrow function before id', '<textarea @input="e => note = e.target.value" id="note"></textarea>', 0, 0),
    ("a single-quoted > before aria-labelledby",
     "<input type='text' x-bind:class='n > 3 ? \"wide\" : \"\"' aria-labelledby='qty-label'>", 0, 0),
    ('a > before a hidden type', '<input :disabled="n > 0" type="hidden" name="k">', 0, 0),
    ('a > before a label for',
     '<label x-show="rows.length > 0" for="qty">Qty</label><input type="text" id="qty">', 0, 0),
    # The fix must not turn into a gate that accepts anything with a quote in it.
    ('a > comparison and still no name', '<select x-show="visibleOptions.length > 1"></select>', 1, 0),
    ('an arrow function and still no name', '<input type="text" @click="() => open = true">', 1, 0),
    ('aria-label after the tag has closed',
     '<input type="text" x-show="n > 1"><span aria-label="Qty"></span>', 1, 0),
]


def run_gate(root: Path) -> tuple[int, str]:
    """Run the gate on `root`, returning its exit code and what it printed on stdout and stderr."""
    out, err = io.StringIO(), io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
        code = form_labels.main(str(root))
    return code, out.getvalue() + '\n--stderr--\n' + err.getvalue()


def make_package(parent: Path, name: str, template: str) -> Path:
    """An estate-shaped checkout: Siteation origin, estate vendor, one template."""
    package = parent / name
    (package / 'view').mkdir(parents=True)
    (package / 'composer.json').write_text(f'{{"name": "nebula/{name}"}}', encoding='utf-8')
    (package / 'view' / 't.phtml').write_text(template, encoding='utf-8')
    subprocess.run(['git', 'init', '-q', str(package)], check=True)
    subprocess.run(['git', '-C', str(package), 'remote', 'add', 'origin',
                    f'git@github.com:Siteation/{name}.git'], check=True)
    return package


def missing_sibling_failures() -> list[str]:
    """A held package that is not checked out is a partial, and a real regression still fails."""
    failures: list[str] = []
    held = sorted(form_labels.CLEAN)
    present, absent = held[1], held[0]
    assert absent != present

    with tempfile.TemporaryDirectory() as tmp:
        # One level down, so the gate's monorepo probe (root.parent.parent) never reads the shared
        # system temp dir, where a stray composer.json hides the missing sibling.
        workspace = Path(tmp) / 'estate'
        workspace.mkdir()
        clean = make_package(Path(workspace), present, '<input type="text" aria-label="Qty">')
        make_package(Path(workspace), 'unrelated-neighbour', '<p>x</p>')
        code, output = run_gate(clean)
        stdout = output.split('\n--stderr--\n')[0].strip()
        last = stdout.splitlines()[-1] if stdout else ''
        if code != 0:
            failures.append(f'missing sibling {absent}: expected exit 0, got {code}\n    {output.strip()[-300:]}')
        if not last.startswith('could not check the siblings:'):
            failures.append(f'missing sibling {absent}: last line must be the partial marker, got {last!r}')

        (clean / 'view' / 't.phtml').write_text('<input type="text">', encoding='utf-8')
        code, _ = run_gate(clean)
        if code != 1:
            failures.append(f'a regression in a present held package must still fail, got exit {code}')

    return failures


def main() -> int:
    # The gate runner passes a package root to every check. This one has no package to read, its
    # fixtures are the input, so the argument is accepted and ignored.
    failures: list[str] = []

    with tempfile.TemporaryDirectory() as workspace:
        path = Path(workspace) / 't.phtml'
        for name, markup, want_unnamed, want_orphans in CASES:
            path.write_text(markup, encoding='utf-8')
            unnamed, orphans = form_labels.scan(path)
            if (len(unnamed), len(orphans)) != (want_unnamed, want_orphans):
                failures.append(
                    f'{name}\n'
                    f'    expected {want_unnamed} unnamed / {want_orphans} orphan, '
                    f'got {len(unnamed)} / {len(orphans)}\n'
                    f'    {markup}'
                )

    failures += missing_sibling_failures()
    checked = len(CASES) + 2

    for failure in failures:
        print(f'FAIL  {failure}')

    print(f'form-labels scanner: {checked} case(s), {len(failures)} wrong.')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
