#!/usr/bin/env python3
"""The BEM gate flags class names where they are used and ignores look-alikes.

Fixtures in a throwaway git repository, so no real tree is pinned.

Usage:  python3 scripts/selftest_no_bem.py
Exit:   0 when the check answers as documented, 1 otherwise.
"""

from __future__ import annotations

import subprocess
import sys
import tempfile
from pathlib import Path

CHECK = Path(__file__).resolve().parent / "check_no_bem.py"
failures: list[str] = []


def run(files: dict[str, str], baseline: str | None) -> subprocess.CompletedProcess[str]:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        for name, text in files.items():
            (root / name).parent.mkdir(parents=True, exist_ok=True)
            (root / name).write_text(text, encoding="utf-8")
        if baseline is not None:
            (root / "dev-tools").mkdir(exist_ok=True)
            (root / "dev-tools/bem-baseline.txt").write_text(baseline, encoding="utf-8")
        subprocess.run(["git", "init", "-q", str(root)], check=True)
        subprocess.run(["git", "-C", str(root), "add", "-A"], check=True)
        return subprocess.run([sys.executable, str(CHECK), str(root)], capture_output=True, text=True)


def expect(label: str, got: int, want: int, done: subprocess.CompletedProcess[str]) -> None:
    if got != want:
        failures.append(f"{label}: exit {got}, wanted {want}\n{done.stdout}{done.stderr}")


CLEAN = {
    "a.css": ":root{--nebula-x:1}.nebula-card{padding:.5rem;background:url(a.b--c.png)}/* .old__thing */",
    "a.phtml": '<div class="nebula-card text-sm"></div>',
    "a.php": "<?php $x = ['id' => 'nebula-card', 'flag' => '--verbose'];\n// 'a__b'",
    "a.ts": "const flag = '--verbose'; el.classList.add('nebula-card');",
}
done = run(CLEAN, "")
expect("look-alikes pass", done.returncode, 0, done)

for name, text, want in [
    ("selector", ".nebula-card__title{color:red}", "a.css: nebula-card__title"),
    ("modifier selector", "a:hover .nebula-btn--ghost{color:red}", "a.css: nebula-btn--ghost"),
    ("template", '<p :class="{\'nebula-card--wide\': wide}"></p>', "a.phtml: nebula-card--wide"),
    ("script", "el.querySelector('.nebula-card__body');", "a.ts: nebula-card__body"),
    ("php array", "<?php return ['class' => 'nebula-control nebula-control--color'];", "a.php: nebula-control--color"),
    ("php inline html", '<?php ?><p class="nebula-card__body"></p>', "a.php: nebula-card__body"),
    ("php dynamic prefix", "<?php $c = 'nebula-chip--' . $tone;", "a.php: nebula-chip--"),
    ("dynamic prefix", "<?= 'x' ?><p class=\"nebula-chip--<?= $tone ?>\"></p>", "a.phtml: nebula-chip--"),
]:
    ext = want.split(":")[0].split(".")[1]
    done = run({f"a.{ext}": text}, "")
    expect(f"{name} fails", done.returncode, 1, done)
    if want not in done.stderr:
        failures.append(f"{name}: output lacks {want!r}\n{done.stderr}")

BUNDLE = '/*! Bundles Tailwind CSS (MIT) */var a=1;if(a>0&&b===c[a-1])a--;el.add("nebula-card__title");'
done = run({"a.js": BUNDLE}, "")
expect("banner bundle skipped", done.returncode, 0, done)
done = run({"a.js": "var x=1;" + BUNDLE}, "")
expect("banner only counts at the start", done.returncode, 1, done)

done = run({"a.css": ".nebula-card__title{color:red}"}, "a.css: nebula-card__title\n")
expect("baselined passes", done.returncode, 0, done)

done = run({"a.css": ".nebula-card{color:red}"}, "a.css: nebula-card__title\n")
expect("stale baseline fails", done.returncode, 1, done)

done = run({"a.css": ".nebula-card__title{}"}, None)
expect("no baseline skips", done.returncode, 0, done)
if not done.stdout.startswith("skip:"):
    failures.append(f"no baseline should print skip:, got {done.stdout!r}")

if failures:
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)
print("BEM gate selftest: every case answered as documented.")
