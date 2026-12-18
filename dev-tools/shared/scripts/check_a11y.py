#!/usr/bin/env python3
"""The accessibility dimensions beyond form labels, measured rather than assumed.

The 2026-08-11 sweep found 350 problems in the ONE dimension that had a detector: controls with no
accessible name. Nothing measured focus order, whether the drawer and modal traps can be escaped by
keyboard, whether focus is visible at all, or whether an Alpine panel announces itself when it
opens. The plan's instruction was explicit and is the reason this file exists before any sweeping
does: **write each detector first, run it to get the real number, then sweep.** A sweep without a
detector is how the 350 stayed invisible.

WHY THESE FOUR AND NOT FIVE

The plan names five dimensions. Four are answerable by reading the source and are here. The fifth,
contrast, is a relationship between token VALUES across the skins, and the estate already has the
right instrument for it — `EditorSkinContrastTest` — so it is extended there rather than
reimplemented as a text scan. A regex that tries to reason about colour is a regex that will be
wrong about `color-mix()` and about a token that resolves through three others.

EACH DIMENSION IS TWO HALVES, AND THIS IS THE STATIC ONE

The same split `check_form_labels.py` documents: a static scan can see that an attribute is absent;
only a rendered page can say whether focus actually moves, or whether the attribute flips. The
runtime halves belong in `tests/playwright/specs/`. This half catches the structural gap — no
`tabindex`, no close affordance, an outline nulled with nothing put back — which is the half that a
new template reintroduces and that no other gate in the estate can see.

    reachability   `@click` on something a keyboard cannot reach
    focus-trap     a dialog with no way out that is not the mouse
    focus-visible  `outline: none` with no replacement
    announcement   an Alpine toggle that never says whether it is open

HOW IT RATCHETS

Identical to check_form_labels.py, deliberately: `CLEAN` lists the packages swept for a given
dimension, and only those are held to zero. Everything else reports its number under "not swept
yet" without failing the build, so the detector can land today and tell the truth about a codebase
nobody has swept. A name in CLEAN matching no directory is a hard failure, for the reason recorded
there: a gate that quietly shrinks when the tree changes is worse than no gate.

Deliberately NOT a per-package error budget. A number to stay under is a baseline, and this estate
has already spent two days emptying one of those.

Usage:  python3 scripts/check_a11y.py [package-root] [--dimension NAME]
Exit:   0 every CLEAN package is at zero in every dimension, 1 otherwise.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_packages, sibling_note  # noqa: E402

from nebula_templates import (  # noqa: E402
    TAG_BODY, attribute, event_handler, has_attribute, line_of, summarise, without_php,
)

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor'}
SKIP_DIRS = frozenset({'.git', 'node_modules', 'vendor', 'Test', 'tests'})

# Packages swept, per dimension. Add a package in the commit that cleans it, never before.
#
# Only packages that actually ship markup are listed. The other four in the estate (nebula-pro,
# nebula-dev-tools, and the two metapackages) have no template and no stylesheet, so holding them
# to zero would be a promise about nothing — and every name here has to keep resolving to a real
# directory, so a list of empty ones is a list that breaks when the tree changes for no benefit.
#
# `docs-nebula-development` IS listed for focus-visible: it ships one stylesheet, the manual-check
# harness, and it was the only place in the estate the detector found candidates.
CLEAN: dict[str, set[str]] = {
    # 7 findings remain, all of them the PageBuilder canvas, which needs keyboard navigation as a
    # FEATURE rather than an attribute. Everything else is held. The count was 11 until the
    # duplicate-control rule landed on 2026-08-17: the media gallery's upload zone had carried a
    # real `browse` button and a written explanation since the first sweep, and three canvas
    # wrappers offer the same `editNode()` from a button in their own HUD.
    'reachability': {
        'docs-nebula-development',
        'module-nebula-category-hero',
        'module-nebula-cms',
        'module-nebula-dashboard',
        'module-nebula-image',
        'module-nebula-translate',
        # The storefront's nine packages, named individually since 2026-08-18. `nebula-storefront`
        # stood here as one name until the sweep learned to expand a monorepo, and an aggregate
        # entry is a weaker promise than it looks: it holds the CONTAINER to zero, so a package
        # inside it that grows a finding is invisible until someone reads the number. Each is
        # measured at zero in every dimension.
        'magento2-checkout',
        'magento2-checkout-skin-shopify',
        'magento2-checkout-storeinfo',
        'magento2-csp-utilities',
        'magento2-layout-strip',
        'magento2-storefront-core',
        'magento2-storefront-pro',
        'magento2-storefront-stack',
        'magento2-theme-storefront',
        'nebula-menu-manager',
    },
    # Zero estate-wide as of 2026-08-17, and the six it used to report were all false. Every
    # user-visible string in this estate is written `<?= $escaper->escapeHtmlAttr(__('Close')) ?>`,
    # and the detector searched text with the PHP blanked out — so it never saw a close button. The
    # `showModal()` clause could not fire either: a dialog is opened from outside its own subtree,
    # which was the only place being searched. Both are fixed; the dimension is real now.
    'focus-trap': {
        'docs-nebula-development',
        'Nebula-Admin',
        'module-nebula-category-hero',
        'module-nebula-cms',
        'module-nebula-dashboard',
        'module-nebula-image',
        'module-nebula-translate',
        'magento2-checkout',
        'magento2-checkout-skin-shopify',
        'magento2-checkout-storeinfo',
        'magento2-csp-utilities',
        'magento2-layout-strip',
        'magento2-storefront-core',
        'magento2-storefront-pro',
        'magento2-storefront-stack',
        'magento2-theme-storefront',
        'nebula-menu-manager',
    },
    # Zero estate-wide, and proven rather than silent: six `outline: none` declarations exist and
    # every one replaces the ring in the same rule.
    'focus-visible': {
        'docs-nebula-development',
        'Nebula-Admin',
        'module-nebula-category-hero',
        'module-nebula-cms',
        'module-nebula-dashboard',
        'module-nebula-image',
        'module-nebula-translate',
        'magento2-checkout',
        'magento2-checkout-skin-shopify',
        'magento2-checkout-storeinfo',
        'magento2-csp-utilities',
        'magento2-layout-strip',
        'magento2-storefront-core',
        'magento2-storefront-pro',
        'magento2-storefront-stack',
        'magento2-theme-storefront',
        'nebula-menu-manager',
    },
    # Zero estate-wide after 17 toggles were given `aria-expanded`. `Nebula-Admin` waited here
    # until 2026-08-14: its seventeenth toggle lives in `NebulaMedia/.../media/browser.phtml`, and
    # that file was carrying ninety uncommitted lines of the media-one-surface work, so claiming
    # the dimension would have rested on an edit nobody could see. The work is committed now and
    # the claim is real — which is the ratchet behaving as intended rather than a delay.
    'announcement': {
        'Nebula-Admin',
        'module-nebula-category-hero',
        'module-nebula-cms',
        'module-nebula-dashboard',
        'module-nebula-image',
        'module-nebula-translate',
        'magento2-checkout',
        'magento2-checkout-skin-shopify',
        'magento2-checkout-storeinfo',
        'magento2-csp-utilities',
        'magento2-layout-strip',
        'magento2-storefront-core',
        'magento2-storefront-pro',
        'magento2-storefront-stack',
        'magento2-theme-storefront',
        'nebula-menu-manager',
    },
}

TAG = re.compile(r'<([a-zA-Z][\w-]*)\b' + TAG_BODY + '>')

# Elements a keyboard reaches on its own. `a` only counts with an href — `<a @click>` with no href
# is a div wearing a hat, and is one of the most common ways this goes wrong.
NATIVELY_INTERACTIVE = {'button', 'input', 'select', 'textarea', 'summary', 'label', 'option'}

# `.away`, `.outside`, `.window` and `.document` INVERT what the directive means: the handler fires
# on a click somewhere ELSE, so the element carrying it is not a click target and asking it to be
# keyboard-reachable is meaningless. They are how Alpine writes "dismiss when the user clicks off
# this dropdown", and there are 27 of them in the estate — the first version of this detector
# counted every one, which is more than a third of what it reported.
#
# `.stop`, `.prevent`, `.self` and `.capture` are real clicks on the element and stay in scope.
# `.self` fires only for a click on the element's OWN box, never on its content. That is the
# other way to write a backdrop: a full-bleed flex container that centres a dialog and closes when
# the padding around it is clicked. By construction the handler cannot be reached through anything
# the user can focus, so there is no keyboard equivalent to ask for — Escape is, and the focus-trap
# dimension asks about that.
NOT_A_CLICK_TARGET = ('away', 'outside', 'window', 'document', 'capture', 'self')

# A handler that reads `$event.target` is DELEGATING: the thing the user clicked is a descendant,
# and this element is the listener rather than the control. The grid's scroll container sets a
# loading flag when the click landed on an `<a>` inside it; the four record managers use
# `@click.capture` for exactly the same reason, which is why `capture` is in the list above. Asking
# a delegation root to be keyboard-reachable is asking the wrong element — the descendants it
# listens for are the controls, and they are judged on their own.
DELEGATES = re.compile(r'\$event\.target|\$event\.currentTarget|\.closest\(')
CLICK = re.compile(
    r'\s(?:@click|x-on:click)((?:\.\w+)*)\s*=', re.IGNORECASE
)


def is_click_target(tag: str) -> bool:
    match = CLICK.search(tag)
    if match is None:
        return False

    modifiers = {m for m in match.group(1).lstrip('.').split('.') if m}

    return not modifiers & set(NOT_A_CLICK_TARGET)

# A backdrop that dismisses on click is a mouse CONVENIENCE, not the only route to the action: the
# keyboard equivalent is Escape, and whether that exists is what the focus-trap dimension asks. The
# first version of this detector flagged every scrim in the estate, which is the kind of noise that
# gets a check ignored the second time it fires — see the two discarded versions of
# check_pro_utilities.py for the same lesson learned more expensively.
#
# The exclusion is by CLASS ALONE and not by what the handler does. It was originally narrowed to
# handlers that visibly dismiss (`= false`, `.close()`), which missed every scrim in the estate
# that calls a named function instead — `closeModal()`, `cancelDelete()`, `closeAddModal()`. A
# `nebula-scrim` is a backdrop by name in this design system; a backdrop exists to be dismissed,
# and what it calls to do that is not this detector's business.
BACKDROP = re.compile(r'scrim|backdrop|overlay', re.IGNORECASE)

# `open = !open`, `this.show = !this.show`, `panel=!panel` — a boolean being flipped.
TOGGLES = re.compile(r'([\w$][\w.$]*)\s*=\s*!\s*\1\b')

DIALOG_OPEN = re.compile(r'<dialog\b' + TAG_BODY + '>', re.IGNORECASE)
# An explicit close affordance written INSIDE the dialog: a close button, a dialog-method form,
# an Escape handler. Searched in the dialog's own subtree, where such a thing has to be.
CLOSE_HINT = re.compile(
    r'\.close\(\)|method\s*=\s*["\']dialog|formmethod\s*=\s*["\']dialog|'
    # The label is matched per quote style rather than with one `["\']` class, because the value is
    # almost always `<?= $escaper->escapeHtmlAttr(__('Close')) ?>` — a class excluding BOTH quote
    # characters stops at the apostrophe before `Close` and never sees the word.
    r'aria-label\s*=\s*"[^"]*close|aria-label\s*=\s*\'[^\']*close|'
    r'@keydown\.escape|x-on:keydown\.escape',
    re.IGNORECASE,
)

# The browser's own exit. `showModal()` makes Escape work and fires `cancel`, which is exactly the
# distinction this detector's docstring draws — but a dialog is opened by code OUTSIDE itself, so
# these can never appear in its subtree and searching for them there found nothing, ever. Searched
# across the whole file instead, and only when the file holds a single dialog: with two, "one of
# them is opened modally" says nothing about which.
OPENED_MODALLY = re.compile(r'showModal\(\)|@cancel|x-on:cancel', re.IGNORECASE)

# `outline: none` / `outline: 0` / `outline-style: none`, and what makes it acceptable.
OUTLINE_OFF = re.compile(r'outline(?:-style)?\s*:\s*(?:none|0)\s*(?:!important)?\s*;', re.IGNORECASE)
FOCUS_VISIBLE = re.compile(r':focus-visible', re.IGNORECASE)

# Something the user can actually see standing in for the ring, in the same rule. `outline` with a
# real value counts too: nulling it and re-declaring it in one block is a way of overriding a
# shorthand, not of removing the affordance.
#
# `(?:-\w+)*` and not `?`: `border-bottom-color` has two hyphen groups, and with `?` the two
# findings in the docs repo's manual-check stylesheet were reported despite replacing the ring with
# exactly that. Whether a 1px underline colour change is a GOOD focus indicator is a contrast
# question and not this detector's to answer — it asks only whether anything was put back.
REPLACEMENT = re.compile(
    r'box-shadow\s*:(?!\s*none)|border(?:-\w+)*\s*:(?!\s*none)|'
    # The lookahead goes immediately after the colon, with the whitespace INSIDE it. Written as
    # `\s*(?!none|0)` the `\s*` backtracks to consume nothing, the lookahead then sees " none"
    # rather than "none", succeeds, and `outline: none` counts as its own replacement — so the
    # detector reported zero on a synthetic file written specifically to make it fire.
    r'outline(?:-style)?\s*:(?!\s*(?:none|0)\b)',
    re.IGNORECASE,
)


def templates_of(package: Path) -> list[Path]:
    return [
        p for p in sorted(package.rglob('*.phtml'))
        if not is_inside(p, package, SKIP_DIRS)
    ]


def stylesheets_of(package: Path) -> list[Path]:
    return [
        p for p in sorted(package.rglob('*.css'))
        # `dist` is built output; a finding there is a duplicate of one in `source` and cannot be
        # fixed where it is reported.
        if not is_inside(p, package, SKIP_DIRS | {'dist'})
    ]


def unreachable_click_targets(path: Path) -> list[str]:
    """`@click` on an element a keyboard user cannot get to.

    A div with a click handler is invisible to Tab. It is not a styling preference — the action
    simply does not exist for anyone not using a mouse, and nothing reports it: the page renders,
    the handler works, and the gate suite is green.

    `tabindex` OR `role` is accepted rather than both. `role="button"` without `tabindex` is still
    wrong, but it is a different and much smaller mistake than no affordance at all, and demanding
    both here would bury the real finding under the pedantic one. The rendered half — tabbing each
    admin route in Playwright — is what proves the element actually receives focus.
    """
    text = without_php(path.read_text(errors='replace'))
    found = []

    for match in TAG.finditer(text):
        tag = match.group(0)
        if not is_click_target(tag):
            continue
        name = match.group(1).lower()
        if name in NATIVELY_INTERACTIVE:
            continue
        # A <dialog> is a container. Focus goes to what is inside it, and a handler on the element
        # itself is a backdrop dismissal; whether it can be left by keyboard is the focus-trap
        # dimension's question, asked properly there.
        if name == 'dialog':
            continue
        if name == 'a' and has_attribute('href', tag):
            continue
        if has_attribute('tabindex', tag) or has_attribute('role', tag):
            continue

        # `aria-hidden="true"` removes the element from the accessibility tree entirely. Asking it
        # to be keyboard-reachable is a contradiction: no assistive technology will ever see it. If
        # such an element is genuinely the only way to reach an action, the bug is the aria-hidden,
        # and it is a different question from this one.
        if (attribute('aria-hidden', tag) or '') == 'true':
            continue
        if BACKDROP.search(attribute('class', tag) or ''):
            continue
        if DELEGATES.search(event_handler('click', tag) or ''):
            continue
        if duplicates_a_real_control(text, name, match.end(), event_handler('click', tag) or ''):
            continue

        found.append(f'{path}:{line_of(text, match.start())}: {summarise(tag)}')

    return found


def duplicates_a_real_control(text: str, name: str, after: int, handler: str) -> bool:
    """The same click, also written on a natively-interactive element inside this one.

    Same reasoning as the backdrop exclusion, and found the same way — by the detector reporting
    something a person had already fixed and explained. The media gallery's upload zone carries
    `@click="$refs.fileInput.click()"` on a div, and inside it sits
    `<button @click.stop="$refs.fileInput.click()">browse</button>`: the button is the keyboard
    affordance and the zone click is the mouse convenience it always was.

    Matched on the handler EXPRESSION being identical, not on "there is a button in here". A
    wrapper that happens to contain some unrelated button is still an action a keyboard cannot
    reach; only the same action, offered twice, is not.
    """
    handler = handler.strip()
    if not handler:
        return False

    for tag in TAG.finditer(text[after:subtree_end(text, name, after)]):
        if tag.group(1).lower() not in NATIVELY_INTERACTIVE:
            continue
        if (event_handler('click', tag.group(0)) or '').strip() == handler:
            return True
    return False


def subtree_end(text: str, name: str, after: int) -> int:
    """Offset of the element's own closing tag, so a sibling's control cannot excuse it.

    Bounding this by a character window instead was the first version, and it is the wrong kind of
    wrong for a detector: a genuinely unreachable div whose handler happened to match a LATER,
    unrelated button would be silently excused. Depth-counting the same tag name is exact for the
    wrappers this rule is about, and when the markup is too tangled to match (an unclosed tag) it
    falls back to the end of the file — which over-excuses rather than mis-locates, and shows up as
    a dimension that will not go to zero rather than one that silently did.
    """
    depth = 1
    pattern = re.compile(rf'</?{re.escape(name)}\b', re.IGNORECASE)
    for match in pattern.finditer(text, after):
        depth += -1 if match.group(0).startswith('</') else 1
        if depth == 0:
            return match.start()
    return len(text)


def dialogs_without_an_exit(path: Path) -> list[str]:
    """A `<dialog>` whose markup offers no way out other than the mouse.

    The browser gives a native `<dialog>` Escape for free — when it is opened with `showModal()`.
    Opened by adding an `open` attribute, or shown by Alpine, it is a box with focus inside it and
    no keyboard exit. Since the template cannot say which way it was opened, this asks for an
    explicit affordance: a close button, `method="dialog"`, or an Escape handler. Any of the three
    means someone thought about it.
    """
    raw = path.read_text(errors='replace')
    text = without_php(raw)
    found = []

    dialogs = list(DIALOG_OPEN.finditer(text))
    # `without_php` blanks character for character, so raw and stripped share every offset and a
    # slice taken from one indexes the other. The tag scan needs the stripped text — an inline
    # `<?= ?>` carries a `>` that ends a tag match early — but the affordance search must run on
    # the RAW text, because every user-visible string in this estate is written
    # `<?= $escaper->escapeHtmlAttr(__('Close')) ?>` and blanking it hid every close button there
    # is. That is why this detector reported six dialogs and all six were false.
    single = len(dialogs) == 1

    for match in dialogs:
        # The dialog's own subtree, approximated by everything up to the matching close tag. Nested
        # dialogs do not occur in this estate; if they ever do, this over-reports rather than
        # under-reports, which is the right direction for a detector.
        end = text.lower().find('</dialog>', match.end())
        stop = end if end != -1 else len(text)

        if CLOSE_HINT.search(raw[match.start():stop]):
            continue
        if single and OPENED_MODALLY.search(raw):
            continue

        found.append(f'{path}:{line_of(text, match.start())}: {summarise(match.group(0))}')

    return found


def outlines_removed_without_replacement(path: Path) -> list[str]:
    """`outline: none` in a rule that puts nothing visible back.

    Removing the focus ring is legitimate and every design system does it — the default ring is
    ugly. Removing it and replacing it with NOTHING means a keyboard user cannot see where they
    are, which is the most disabling thing a stylesheet can do and the least likely to be noticed
    by anyone testing with a mouse.

    THE FIRST VERSION OF THIS ASKED THE WRONG QUESTION and would have shipped four findings, all of
    them wrong. It looked for `:focus-visible` anywhere in the FILE, on the theory that a ring is
    nulled in one place and restored nearby. Every one of the four — two in the admin, two in
    passkey — nulls the outline and replaces it with a `box-shadow` ring in the very same rule,
    which is a correct focus style. Reporting those would have been the second time this estate
    shipped a check that was wrong on first contact, and the first one (check_pro_utilities) took
    two discarded versions to get right.

    So: read the enclosing rule block and accept any visible replacement — a `box-shadow`, a
    `border`, or an outline restored with a real value. A file-level `:focus-visible` still counts,
    for the genuine case of a reset rule paired with a restore rule further down.

    What this deliberately does NOT flag: using `:focus` where `:focus-visible` was meant. That
    shows the ring on mouse click too, which is a design nit and not an accessibility failure. A
    detector that mixes the two teaches people to ignore it.
    """
    text = path.read_text(errors='replace')
    if not OUTLINE_OFF.search(text):
        return []

    found = []
    for match in OUTLINE_OFF.finditer(text):
        block_start = text.rfind('{', 0, match.start())
        block_end = text.find('}', match.end())
        block = text[block_start:block_end if block_end != -1 else len(text)]

        if REPLACEMENT.search(block):
            continue
        if FOCUS_VISIBLE.search(text):
            continue

        found.append(f'{path}:{line_of(text, match.start())}: {summarise(match.group(0), 60)}')

    return found


def toggles_that_do_not_announce(path: Path) -> list[str]:
    """An Alpine toggle with no `aria-expanded`.

    A screen reader reads a toggle without `aria-expanded` as a plain button: it says nothing about
    whether the thing it controls is open, and nothing changes when it is pressed. The user has no
    way to know the click did anything.

    Narrowed to handlers that flip a boolean the same file also drives an `x-show`/`x-collapse`
    with, so a `@click` that navigates or submits is not dragged in. That narrowing is what makes
    the number worth reading: a version of this that flagged every `@click` reported hundreds and
    would have been ignored.
    """
    text = without_php(path.read_text(errors='replace'))
    shown = set(re.findall(r'(?:x-show|x-if)\s*=\s*["\']\s*!?\s*([\w$][\w.$]*)', text))
    if not shown:
        return []

    found = []
    for match in TAG.finditer(text):
        tag = match.group(0)
        handler = event_handler('click', tag)
        if handler is None:
            continue
        if has_attribute('aria-expanded', tag):
            continue
        # A switch or a checkbox announces itself with `aria-checked`; `aria-expanded` would be
        # wrong on one, not missing. The tax-rate range toggle is a correctly built
        # `role="switch"` with `:aria-checked` and was reported as a defect.
        if (attribute('role', tag) or '') in ('switch', 'checkbox') and has_attribute('aria-checked', tag):
            continue
        if not any(name in shown for name, in ((m.group(1),) for m in TOGGLES.finditer(handler))):
            continue

        found.append(f'{path}:{line_of(text, match.start())}: {summarise(tag)}')

    return found


DIMENSIONS = {
    'reachability': ('templates', unreachable_click_targets, '@click a keyboard cannot reach'),
    'focus-trap': ('templates', dialogs_without_an_exit, 'dialog with no keyboard exit'),
    'focus-visible': ('styles', outlines_removed_without_replacement, 'outline removed, nothing put back'),
    'announcement': ('templates', toggles_that_do_not_announce, 'toggle with no aria-expanded'),
}


def main(argv: list[str]) -> int:
    positional = [a for a in argv if not a.startswith('-')]
    root = Path(positional[0] if positional else '.').resolve()

    only = None
    if '--dimension' in argv:
        only = argv[argv.index('--dimension') + 1]
        if only not in DIMENSIONS:
            print(f'unknown dimension {only!r}. Known: {", ".join(DIMENSIONS)}', file=sys.stderr)
            return 1

    siblings = estate_packages(root)
    names = {p.name for p in siblings}
    enforced_anywhere = {n for d in CLEAN.values() for n in d}

    # Same two runs as check_form_labels.py, and the same rule: a repository cloned on its own has
    # no siblings, so the CLEAN list there names packages that were never expected to be present,
    # and asserting over it reported the whole estate as missing.
    standalone = names <= {root.name}

    # ARE WE SWEEPING THE ESTATE, OR ONE MONOREPO'S PACKAGES?
    #
    # The sweep discovers packages beside itself, so what "beside" means depends on where it runs.
    # In the developer checkout the neighbours are repositories and CLEAN is a statement about all
    # of them. Inside a monorepo — `nebula-pro/packages/`, since 2026-08-18 — the neighbours are
    # that repository's own packages, and the CLEAN entries naming OTHER repositories are not
    # missing, they are simply somewhere else. Asserting over them there reported the admin and the
    # storefront as having stopped being swept, from a run that was never looking at them.
    #
    # The tell is two directories up: `nebula-pro/packages/module-nebula-cms` sits inside a
    # repository that carries a composer.json, while `package-source/siteation/Nebula-Admin` sits
    # in a plain directory of checkouts that does not.
    in_monorepo = (root.parent.parent / 'composer.json').is_file()

    if standalone and root.name not in enforced_anywhere:
        print(f'skip: {root.name} has not been swept for accessibility, so nothing here is held '
              f'to zero. Sweep it, then add it to CLEAN in the same commit.')

        return 0

    # A held package that is not beside this one is a package this run could not read, which is the
    # same state as a bare checkout: report what was swept and say the rest was not, as a partial.
    # Failing here made a missing sibling look like a regression in the code under test.
    missing = [] if standalone or in_monorepo else sorted(enforced_anywhere - names)
    if missing:
        print('Held to zero but not checked out beside this one, so not swept in this run:\n  '
              + '\n  '.join(missing)
              + '\nIf a package was renamed or absorbed, rename or remove its entry in CLEAN.')

    selected = {k: v for k, v in DIMENSIONS.items() if only is None or k == only}
    failed = False
    totals = {name: 0 for name in selected}
    detail: list[str] = []

    header = f'{"package":34}' + ''.join(f'{name:>16}' for name in selected)
    print(header)
    print('-' * len(header))

    for package in siblings:
        counts = {}
        for name, (kind, detector, _) in selected.items():
            sources = templates_of(package) if kind == 'templates' else stylesheets_of(package)
            findings = [line for source in sources for line in detector(source)]
            counts[name] = findings
            totals[name] += len(findings)

            if package.name in CLEAN[name] and findings:
                failed = True
                detail.append(f'\n{package.name} regressed on {name}:')
                detail += [f'    {line}' for line in findings]

        if not any(counts.values()) and package.name not in {n for d in CLEAN.values() for n in d}:
            continue

        row = f'{package.name:34}'
        for name in selected:
            mark = '' if package.name in CLEAN[name] else '*'
            row += f'{str(len(counts[name])) + mark:>16}'
        print(row)

    print('-' * len(header))
    print(f'{"TOTAL":34}' + ''.join(f'{totals[name]:>16}' for name in selected))
    print('\n* not swept yet — reported, not enforced. Held to zero: '
          + (', '.join(sorted({n for d in CLEAN.values() for n in d})) or 'nothing, so far.'))

    for name, (_, _, what) in selected.items():
        print(f'  {name:<14} {what}')

    if detail:
        print('\n'.join(detail), file=sys.stderr)

    # Last, so it is what a one-line runner like `nebula-gates` shows. A gate that reports "PASS"
    # while holding 93 findings needs to say the number in the same breath, or the summary line is
    # worse than no summary line.
    enforced = sorted({n for d in CLEAN.values() for n in d})
    print(
        '\na11y: ' + ', '.join(f'{totals[n]} {n}' for n in selected)
        + f' — {len(enforced)} package(s) enforced'
        + (f' ({", ".join(enforced)})' if enforced else ', so nothing here fails yet')
        + '.'
    )

    # The line above names the enforced roster, which is an estate-wide claim, and on a bare
    # checkout only one of those packages was actually read. Say so last so the runner reports a
    # partial rather than a pass over a roster it never saw.
    note = sibling_note(root, 'only this package could be swept for accessibility')
    if note is None and missing:
        note = (f'could not check the siblings: {len(missing)} held package(s) are not checked out '
                f'beside {root.name}, so they were not swept for accessibility')
    if note:
        print(note)

    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
