#!/usr/bin/env python3
"""The a11y detectors answer correctly on markup whose answer is known.

WHY THIS EXISTS

`check_a11y.py` reported six trapped dialogs for three days and all six were false. Every
user-visible string in this estate is written `<?= $escaper->escapeHtmlAttr(__('Close')) ?>`, the
detector searched text with the PHP blanked out, and so it never saw a close button in its life.
Its `showModal()` clause could not fire either — a dialog is opened from outside its own subtree,
which was the only place being searched.

Nothing caught that, because nothing ever asked the detector a question whose answer was known in
advance. A gate reporting a number nobody can check is not evidence, it is a number; the estate has
learned this about `nebula-grid.js` and about the pro-utilities check, and this is the same lesson
about the checks themselves.

WHAT IT ASSERTS

Small markup fixtures, one per behaviour the detector claims, in BOTH directions. The negative
cases matter more than the positive ones: a detector that has been over-narrowed reports zero and
looks like success, which is exactly the failure that happened.

Fixtures rather than real templates on purpose. A real template pinned here would fail the day
someone improves it, which trains people to edit the expectation.

Usage:  python3 scripts/selftest_a11y.py
Exit:   0 when every detector answers as documented, 1 otherwise.
"""

from __future__ import annotations

import contextlib
import io
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import check_a11y as a11y  # noqa: E402

# (name, markup, expected finding count)
REACHABILITY: list[tuple[str, str, int]] = [
    ('a div with a click handler and nothing else', '<div @click="go(1)"><span>x</span></div>', 1),
    ('a button offering the same click inside it', '<div @click="go(1)"><button @click.stop="go(1)">b</button></div>', 0),
    ('a button offering a DIFFERENT click', '<div @click="go(1)"><button @click.stop="go(2)">b</button></div>', 1),
    # The duplicate must be the element's own child. A sibling's button is a different control in a
    # different place, and accepting it would excuse most of the canvas.
    ('the same click on a SIBLING button', '<div @click="go(1)"><span>x</span></div><button @click="go(1)">b</button>', 1),
    ('the same click on a nested sibling', '<div @click="go(1)"><div>x</div></div><div><button @click="go(1)">b</button></div>', 1),
    # A span is not an affordance no matter what it carries, so both elements are reported.
    ('the same click on an inner span', '<div @click="go(1)"><span @click="go(1)">x</span></div>', 2),
    ('a nested same-tag element before the control', '<div @click="go(1)"><div><p>x</p></div><button @click="go(1)">b</button></div>', 0),
    ('tabindex still exempts', '<div tabindex="0" @click="go(1)">x</div>', 0),
    ('role still exempts', '<div role="button" @click="go(1)">x</div>', 0),
    ('a real button is never reported', '<button @click="go(1)">b</button>', 0),
    ('a backdrop is a mouse convenience', '<div class="nebula-scrim" @click="closeModal()"></div>', 0),
    ('.away inverts what the handler means', '<div @click.away="close()">x</div>', 0),
    ('aria-hidden cannot be asked to be reachable', '<div aria-hidden="true" @click="go(1)">x</div>', 0),
    # A `>` inside a quoted value (an Alpine comparison or arrow function) does not end the tag, so
    # what comes after it is still read (#57).
    ('a click after a > comparison', '<div x-show="n > 1" @click="go(1)">x</div>', 1),
    ('tabindex after an arrow function', '<div @click="() => go(1)" tabindex="0">x</div>', 0),
    ('aria-hidden after an arrow function', '<div @click="() => go(1)" aria-hidden="true">x</div>', 0),
    ('the same click on a button, after a > comparison',
     '<div @click="go(1)"><button x-show="n > 0" @click.stop="go(1)">b</button></div>', 0),
]

FOCUS_TRAP: list[tuple[str, str, int]] = [
    ('a dialog with no way out at all', '<dialog open><p>hi</p></dialog>', 1),
    # The case that made every finding false: the label is real, the PHP around it is not the point.
    ('a close button whose label is PHP', """<dialog open><button aria-label="<?= $escaper->escapeHtmlAttr(__('Close')) ?>">x</button></dialog>""", 0),
    ('a close button with a plain label', '<dialog open><button aria-label="Close">x</button></dialog>', 0),
    ('a dialog-method form', '<dialog open><form method="dialog"><button>ok</button></form></dialog>', 0),
    ('an escape handler on the dialog', '<dialog open @keydown.escape="close()"><p>hi</p></dialog>', 0),
    ('a close() call inside it', '<dialog open><button @click="$el.close()">x</button></dialog>', 0),
    # The opener is necessarily outside the dialog, which is why it is searched for file-wide.
    ('one dialog, opened with showModal elsewhere', '<script>d.showModal()</script><dialog><p>hi</p></dialog>', 0),
    # ...and why that relaxation stops at one: with two, "something here is opened modally" says
    # nothing about which.
    ('two dialogs, one showModal elsewhere', '<script>a.showModal()</script><dialog><p>1</p></dialog><dialog><p>2</p></dialog>', 2),
    ('a close button AFTER the dialog closes', '<dialog open><p>hi</p></dialog><button aria-label="Close">x</button>', 1),
    ('a label that says Open rather than Close', '<dialog open><button aria-label="Open">x</button></dialog>', 1),
]

FOCUS_VISIBLE: list[tuple[str, str, int]] = [
    ('outline removed and nothing put back', '.a:focus { outline: none; }', 1),
    ('outline removed, box-shadow put back', '.a:focus { outline: none; box-shadow: 0 0 0 2px blue; }', 0),
    ('outline removed, a new outline put back', '.a:focus { outline: none; outline: 2px solid blue; }', 0),
    ('no outline rule at all', '.a { color: red; }', 0),
]

PANEL = '<div x-show="open">panel</div>'

ANNOUNCEMENT: list[tuple[str, str, int]] = [
    ('a toggle that never says whether it is open', f'<button @click="open = !open">menu</button>{PANEL}', 1),
    ('the same toggle with aria-expanded', f'<button @click="open = !open" :aria-expanded="open">menu</button>{PANEL}', 0),
    ('a button that is not a toggle', f'<button @click="save()">save</button>{PANEL}', 0),
    # The narrowing itself: a flip of something nothing shows is not a disclosure widget.
    ('a flip of a boolean nothing shows', '<button @click="open = !open">menu</button>', 0),
    # A switch announces with aria-checked; aria-expanded would be wrong on it, not missing.
    ('a role=switch with aria-checked', f'<button role="switch" :aria-checked="open" @click="open = !open">s</button>{PANEL}', 0),
    ('aria-expanded after a > comparison',
     f'<button :class="n > 1 && \'wide\'" @click="open = !open" :aria-expanded="open">menu</button>{PANEL}', 0),
    ('a toggle after a > comparison, still silent',
     f'<button :class="n > 1 && \'wide\'" @click="open = !open">menu</button>{PANEL}', 1),
]

SUITES = [
    ('reachability', REACHABILITY, 'templates', 't.phtml'),
    ('focus-trap', FOCUS_TRAP, 'templates', 't.phtml'),
    ('focus-visible', FOCUS_VISIBLE, 'styles', 't.css'),
    ('announcement', ANNOUNCEMENT, 'templates', 't.phtml'),
]


def run_gate(root: Path) -> tuple[int, str]:
    """Run the gate on `root`, returning its exit code and what it printed on stdout and stderr."""
    out, err = io.StringIO(), io.StringIO()
    with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
        code = a11y.main([str(root)])
    return code, out.getvalue() + '\n--stderr--\n' + err.getvalue()


def make_package(parent: Path, name: str, template: str) -> Path:
    """A estate-shaped checkout: Siteation origin, estate vendor, one template."""
    package = parent / name
    (package / 'view').mkdir(parents=True)
    (package / 'composer.json').write_text(f'{{"name": "nebula/{name}"}}', encoding='utf-8')
    (package / 'view' / 't.phtml').write_text(template, encoding='utf-8')
    subprocess.run(['git', 'init', '-q', str(package)], check=True)
    subprocess.run(['git', '-C', str(package), 'remote', 'add', 'origin',
                    f'git@github.com:Siteation/{name}.git'], check=True)
    return package


def nested_workspace(tmp: str) -> str:
    """A workspace one level inside `tmp`, so the gate's monorepo probe (`root.parent.parent`) reads
    a directory this test owns and not the shared system temp dir, where a stray composer.json
    turns a missing sibling into a monorepo and the partial marker never prints."""
    workspace = Path(tmp) / 'estate'
    workspace.mkdir()
    return str(workspace)


def missing_sibling_failures() -> list[str]:
    """A held package that is not checked out is a partial, and a real regression still fails."""
    failures: list[str] = []
    held = sorted(a11y.CLEAN['reachability'])
    present, absent = held[1], held[0]
    assert absent != present

    with tempfile.TemporaryDirectory() as tmp:
        workspace = nested_workspace(tmp)
        clean = make_package(Path(workspace), present, '<button @click="go(1)">b</button>')
        make_package(Path(workspace), 'unrelated-neighbour', '<p>x</p>')
        code, output = run_gate(clean)
        stdout = output.split('\n--stderr--\n')[0].strip()
        last = stdout.splitlines()[-1] if stdout else ''
        if code != 0:
            failures.append(f'missing sibling {absent}: expected exit 0, got {code}\n    {output.strip()[-300:]}')
        if not last.startswith('could not check the siblings:'):
            failures.append(f'missing sibling {absent}: last line must be the partial marker, got {last!r}')

        (clean / 'view' / 't.phtml').write_text('<div @click="go(1)">x</div>', encoding='utf-8')
        code, _ = run_gate(clean)
        if code != 1:
            failures.append(f'a regression in a present held package must still fail, got exit {code}')

    return failures


def main() -> int:
    # The gate runner passes a package root to every check. This one has no package to read — its
    # fixtures are the input — so the argument is accepted and ignored rather than made an error.
    failures: list[str] = []
    checked = 0

    with tempfile.TemporaryDirectory() as workspace:
        for dimension, cases, _, filename in SUITES:
            detector = a11y.DIMENSIONS[dimension][1]
            for name, markup, expected in cases:
                path = Path(workspace) / filename
                path.write_text(markup, encoding='utf-8')
                actual = len(detector(path))
                checked += 1
                if actual != expected:
                    failures.append(
                        f'{dimension}: {name}\n'
                        f'    expected {expected} finding(s), got {actual}\n'
                        f'    {markup}'
                    )

    failures += missing_sibling_failures()
    checked += 2

    for failure in failures:
        print(f'FAIL  {failure}')

    print(f'a11y detectors: {checked} case(s) across {len(SUITES)} dimension(s), {len(failures)} wrong.')
    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
