#!/usr/bin/env python3
"""The mirror guard plans and applies what it documents, against a fake GitHub.

WHY THIS EXISTS

A guard that silently inspects nothing looks the same as one that found nothing to do, which is
the failure this repository's gates exist to catch. So the cases here fix the answers: how the
mirror lists are read from the splits.json of all four sources, that a file that parses to
nothing is an error, that a dry run writes nothing, that an apply turns
issues off and closes pull requests with the pointer, and that a mirror already guarded is left
alone.

Usage:  python3 scripts/selftest_guard_mirrors.py
Exit:   0 when the guard behaves as documented, 1 otherwise.
"""

from __future__ import annotations

import base64
import io
import json
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

import guard_mirrors as guard  # noqa: E402  (needs the scripts dir on the path first)

SPLITS = json.dumps({"_comment": ["x"], "splits": [{"prefix": "code/A", "package": "n/a", "repo": "Nebula-Suite/mirror-a"}]})


SPLITS_PATH = "dev-tools/splits.json"


def splits(*names: str) -> str:
    """A splits.json listing packages/<name> mirrored to Nebula-Suite/<name>."""
    return json.dumps({"splits": [{"prefix": f"packages/{n}", "package": f"nebula/{n}", "repo": f"Nebula-Suite/{n}"} for n in names]})


class Fake:
    """A GitHub holding the source files and a few mirrors; records every write."""

    def __init__(self) -> None:
        self.writes: list[tuple[str, str, dict]] = []
        self.repos = {
            "Nebula-Suite/mirror-a": {"has_issues": True, "archived": False, "pulls": [{"number": 7}]},
            "Nebula-Suite/magento2-one": {"has_issues": False, "archived": False, "pulls": []},
            "Nebula-Suite/magento2-two": {"has_issues": True, "archived": True, "pulls": []},
            "Nebula-Suite/module-nebula-pro-one": {"has_issues": False, "archived": False, "pulls": []},
            "Nebula-Suite/nebula-menu-manager": {"has_issues": False, "archived": False, "pulls": []},
        }
        self.files = {
            ("Nebula-Suite/nebula-admin", SPLITS_PATH): SPLITS,
            ("Nebula-Suite/nebula-pro", SPLITS_PATH): splits("module-nebula-pro-one", "nebula-menu-manager"),
            ("Nebula-Suite/nebula-sample", SPLITS_PATH): splits("magento2-two"),
            ("Nebula-Suite/nebula-storefront", SPLITS_PATH): splits("magento2-one"),
        }

    def __call__(self, method: str, path: str, **fields):
        if method != "GET":
            self.writes.append((method, path, fields))
            return None
        base, _, _ = path.partition("?")
        parts = base.split("/")
        repo = "/".join(parts[1:3])
        if len(parts) > 3 and parts[3] == "contents":
            text = self.files.get((repo, "/".join(parts[4:])))
            if text is None:
                raise guard.GhError("HTTP 404 Not Found", 404)
            return {"content": base64.b64encode(text.encode()).decode()}
        if repo not in self.repos:
            raise guard.GhError("HTTP 404 Not Found", 404)
        if len(parts) > 3 and parts[3] == "pulls":
            return self.repos[repo]["pulls"]
        return self.repos[repo]


def expect(condition: bool, message: str, problems: list[str]) -> None:
    if not condition:
        problems.append(message)


def main() -> int:
    problems: list[str] = []

    for source in guard.SOURCES:
        mirrors = guard.mirrors_from_splits(splits("one", "two"), source)
        expect([m.repo for m in mirrors] == ["Nebula-Suite/one", "Nebula-Suite/two"], f"{source}: splits read wrong: {mirrors}", problems)
        expect(mirrors[0].folder == "packages/one" and mirrors[0].source == source, f"{source}: folder and source kept", problems)
    expect(sorted(guard.SOURCES) == sorted(f"Nebula-Suite/nebula-{n}" for n in ("admin", "storefront", "pro", "sample")), "the four sources are read", problems)
    for bad in ("{}", '{"splits": []}', '{"splits": {}}', "not json", '{"splits": [{"prefix": "p"}]}'):
        try:
            guard.mirrors_from_splits(bad, "x")
            problems.append(f"a splits.json of {bad!r} must raise, not read as no mirrors")
        except ValueError:
            pass
    for source in guard.SOURCES:
        fake = Fake()
        fake.files[(source, SPLITS_PATH)] = "{}"
        mirrors, errors = guard.collect_mirrors(fake)
        expect(len(errors) == 1 and source in errors[0], f"{source} without a splits list is reported: {errors}", problems)

    fake = Fake()
    out = io.StringIO()
    code = guard.run(fake, apply=False, out=out)
    expect(code == 0, "dry run exits 0", problems)
    expect(fake.writes == [], f"dry run wrote: {fake.writes}", problems)
    text = out.getvalue()
    expect("5 mirror(s)" in text.splitlines()[0], "five mirrors counted across the four sources", problems)
    expect("mirror-a  would: issues off, close PR #7" in text, "mirror-a plan reported", problems)
    expect("magento2-one  already guarded" in text, "guarded mirror left alone", problems)
    expect("magento2-two  ARCHIVED" in text, "archived mirror reported", problems)

    fake = Fake()
    code = guard.run(fake, apply=True, out=io.StringIO())
    expect(code == 0, "apply exits 0", problems)
    methods = [(m, p) for m, p, _ in fake.writes]
    expect(methods == [
        ("PATCH", "repos/Nebula-Suite/mirror-a"),
        ("POST", "repos/Nebula-Suite/mirror-a/issues/7/comments"),
        ("PATCH", "repos/Nebula-Suite/mirror-a/pulls/7"),
    ], f"apply wrote the wrong calls: {methods}", problems)
    expect(fake.writes[0][2] == {"has_issues": False}, "issues turned off with a boolean", problems)
    expect("code/A" in fake.writes[1][2]["body"] and "nebula-admin" in fake.writes[1][2]["body"], "comment names source and folder", problems)

    fake = Fake()
    fake.files[("Nebula-Suite/nebula-sample", SPLITS_PATH)] = json.dumps({"splits": [{"prefix": "p", "package": "n/p", "repo": "Nebula-Suite/mirror-a"}]})
    mirrors, errors = guard.collect_mirrors(fake)
    expect(len(errors) == 1 and "mirror-a" in errors[0] and sum(m.repo.endswith("mirror-a") for m in mirrors) == 1, f"a mirror claimed twice is kept once and reported: {errors}", problems)

    fake = Fake()
    del fake.repos["Nebula-Suite/mirror-a"]
    out = io.StringIO()
    guard.run(fake, apply=True, out=out)
    expect("mirror-a  MISSING" in out.getvalue() and fake.writes == [], "a missing mirror is reported and skipped", problems)

    fake = Fake()
    fake.files[("Nebula-Suite/nebula-pro", SPLITS_PATH)] = "not json"
    out = io.StringIO()
    code = guard.run(fake, apply=True, out=out)
    expect(code == 1, "a broken splits.json exits 1", problems)
    expect("nebula-pro  SKIPPED" in out.getvalue(), "the broken source is named", problems)
    expect(("PATCH", "repos/Nebula-Suite/mirror-a") in [(m, p) for m, p, _ in fake.writes], "the other sources are still guarded", problems)
    fake = Fake()
    fake.files[("Nebula-Suite/nebula-admin", SPLITS_PATH)] = splits("mirror-a")
    del fake.files[("Nebula-Suite/nebula-pro", SPLITS_PATH)]
    out = io.StringIO()
    expect(guard.run(fake, apply=True, out=out) == 1 and "nebula-pro  SKIPPED" in out.getvalue(), "an unreadable splits.json skips that source and exits 1", problems)

    foreign = {"prefix": "p", "package": "x/y", "repo": "elsewhere/victim"}
    for target, why in (("elsewhere/victim", "owner is not"), ("Nebula-Suite/nebula-pro", "source repository"), ("Nebula-Suite/has-splits", "carries a")):
        fake = Fake()
        fake.repos["elsewhere/victim"] = {"has_issues": True, "archived": False, "pulls": [{"number": 1}]}
        fake.repos["Nebula-Suite/nebula-pro"] = {"has_issues": True, "archived": False, "pulls": [{"number": 1}]}
        fake.repos["Nebula-Suite/has-splits"] = {"has_issues": True, "archived": False, "pulls": [{"number": 1}]}
        fake.files[("Nebula-Suite/has-splits", SPLITS_PATH)] = splits("x")
        fake.files[("Nebula-Suite/nebula-sample", SPLITS_PATH)] = json.dumps({"splits": [{**foreign, "repo": target}]})
        out = io.StringIO()
        code = guard.run(fake, apply=True, out=out)
        expect(code == 1 and f"{target}  REFUSED  " in out.getvalue() and why in out.getvalue(), f"{target} is refused ({why}):\n{out.getvalue()}", problems)
        expect(not any(target in path for _, path, _ in fake.writes), f"{target} was written to: {fake.writes}", problems)
        expect(any("mirror-a" in path for _, path, _ in fake.writes), f"{target}: the other mirrors were still guarded", problems)

    class Boom(Fake):
        def __call__(self, method, path, **fields):
            if "magento2-one" in path and method == "GET" and "contents" not in path:
                raise RuntimeError("boom")
            return super().__call__(method, path, **fields)

    fake = Boom()
    out = io.StringIO()
    code = guard.run(fake, apply=True, out=out)
    expect(code == 1 and "magento2-one  FAILED  boom" in out.getvalue(), "an unexpected error on one mirror is reported and exits 1", problems)
    expect(("PATCH", "repos/Nebula-Suite/mirror-a") in [(m, p) for m, p, _ in fake.writes], "the mirrors after a failure are still guarded", problems)

    calls = []

    def flaky(stderr_list):
        def run(command, **_):
            calls.append(command)
            stderr = stderr_list[min(len(calls) - 1, len(stderr_list) - 1)]
            return subprocess.CompletedProcess(command, 1 if stderr else 0, "{}", stderr)
        return run

    real_run, real_sleep = subprocess.run, guard.time.sleep
    guard.time.sleep = lambda _: None
    try:
        subprocess.run = flaky(["net/http: TLS handshake timeout", "", ""])
        guard.gh_api("GET", "repos/x/y")
        expect(len(calls) == 2, f"a network error on a read is retried once and recovers: {len(calls)} calls", problems)
        calls.clear()
        subprocess.run = flaky(["gh: Not Found (HTTP 404)"])
        try:
            guard.gh_api("GET", "repos/x/y")
        except guard.GhError:
            pass
        expect(len(calls) == 1, f"a 404 is not retried: {len(calls)} calls", problems)
        calls.clear()
        subprocess.run = flaky(["net/http: TLS handshake timeout"])
        try:
            guard.gh_api("GET", "repos/x/y")
        except guard.GhError:
            pass
        expect(len(calls) == guard.ATTEMPTS, f"a persistent network error stops after {guard.ATTEMPTS} attempts: {len(calls)} calls", problems)
        calls.clear()
        try:
            guard.gh_api("PATCH", "repos/x/y")
        except guard.GhError:
            pass
        expect(len(calls) == 1, f"a write is never retried: {len(calls)} calls", problems)
    finally:
        subprocess.run, guard.time.sleep = real_run, real_sleep

    for problem in problems:
        print(f"FAIL: {problem}")
    if not problems:
        print("ok: mirror lists read, dry run writes nothing, apply guards, archived/missing/duplicate handled")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
