#!/usr/bin/env python3
"""The grid-columns gate flags fixed repeat counts and leaves token-driven grids alone.

Fixtures in a throwaway git repository.

Usage:  python3 scripts/selftest_grid_columns.py
Exit:   0 when the check answers as documented, 1 otherwise.
"""

from __future__ import annotations

import subprocess
import sys
import tempfile
from pathlib import Path

CHECK = Path(__file__).resolve().parent / "check_grid_columns.py"
failures: list[str] = []


def run(files: dict[str, str], mode: str | None) -> subprocess.CompletedProcess[str]:
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        for name, text in files.items():
            (root / name).parent.mkdir(parents=True, exist_ok=True)
            (root / name).write_text(text, encoding="utf-8")
        if mode is not None:
            (root / "dev-tools").mkdir(exist_ok=True)
            (root / "dev-tools/grid-columns-gate").write_text(mode + "\n", encoding="utf-8")
        subprocess.run(["git", "init", "-q", str(root)], check=True)
        subprocess.run(["git", "-C", str(root), "add", "-A"], check=True)
        return subprocess.run([sys.executable, str(CHECK), str(root)], capture_output=True, text=True)


def expect(label: str, done: subprocess.CompletedProcess[str], code: int, text: str = "") -> None:
    if done.returncode != code or text not in done.stdout:
        failures.append(f"{label}: exit {done.returncode} (wanted {code}), wanted {text!r}\n{done.stdout}{done.stderr}")


CLEAN = {
    "a.css": ".a{grid-template-columns:repeat(auto-fill,minmax(var(--grid-card-min),1fr))}"
    ".b{grid-template-columns:repeat(auto-fit,minmax(10rem,1fr))}.c{grid-template-columns:repeat(var(--n),1fr)}"
    "/* .d{grid-template-columns:repeat(3,1fr)} */.e{grid-template-columns:1fr;gap:repeat(3,1px)}",
}
expect("token grids pass", run(CLEAN, "error"), 0, "0 fixed")

fixed = {"a.css": ".a{\n  color:red;\n  grid-template-columns: repeat(3, 1fr);\n}"}
expect("warn annotates, exits 0", run(fixed, "warn"), 0, "::warning file=a.css,line=3::")
expect("error fails", run(fixed, "error"), 1, "::error file=a.css,line=3::")
expect("scss minmax count", run({"a.scss": ".a{grid-template-columns:repeat( 4 , minmax(0,1fr))}"}, "error"), 1)
expect("style block in template", run({"a.phtml": "<p></p>\n<style>.a{grid-template-columns:repeat(2,1fr)}</style>"}, "warn"), 0, "a.phtml,line=2")
expect("no marker skips", run(fixed, None), 0, "skip:")

bad = run(fixed, "loud")
expect("bad mode fails", bad, 1)

if failures:
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)
print("grid-columns gate selftest: every case answered as documented.")
