#!/usr/bin/env python3
"""Overlapping split runs publish everything they should, and never push to one mirror together.

WHY THIS EXISTS

The shared split workflow kept one concurrency group per repository. GitHub holds one pending run
per group and drops the older, so a tag push queued behind a running split was lost when the next
push to main arrived, and the tag never reached the mirrors (#48). The fix is a group per ref plus a
lock ref on each mirror, which lets runs of different refs overlap safely.

This runs the real steps of `.github/workflows/split.yml` (Split, Lock the mirror, Read the mirror
and decide, Push main, Push tag, Unlock the mirror), taken out of the YAML as written, in bash
against a real source repository with real `git subtree split`, and bare repositories standing in
for the mirror (git's `url.insteadOf` redirects the GitHub URL). Only token minting, the guards and
the target resolution are left out. Main push, tag push and main push in quick succession are run
overlapped, in many timings, and every one must land.

Usage:  python3 scripts/selftest_split_concurrency.py
Exit:   0 when the workflow behaves as documented, 1 otherwise.
"""

from __future__ import annotations

import os
import random
import re
import shutil
import subprocess
import sys
import tempfile
import threading
import time
from pathlib import Path

WORKFLOW = Path(__file__).resolve().parent.parent / ".github" / "workflows" / "split.yml"
SOURCE = "Nebula-Suite/source"
MIRROR = "Nebula-Suite/pkg"
PREFIX = "packages/pkg"
STEPS = ("Split", "Lock the mirror", "Read the mirror and decide what to publish", "Push main", "Push tag", "Unlock the mirror")

failures: list[str] = []


def expect(condition: bool, message: str) -> None:
    if not condition:
        failures.append(message)


def parse_steps() -> dict[str, dict]:
    """The split job's steps by name: id, `if`, env mapping and run script, as the YAML states them."""
    text = WORKFLOW.read_text()
    job = text[text.index("\n  split:\n"):]
    steps: dict[str, dict] = {}
    for chunk in re.split(r"\n      - name: ", job)[1:]:
        name, _, body = chunk.partition("\n")
        step = {"id": None, "if": None, "env": {}, "run": None}
        lines = body.split("\n")
        i = 0
        while i < len(lines):
            line = lines[i]
            if m := re.match(r"^        id: (\S+)", line):
                step["id"] = m.group(1)
            elif m := re.match(r"^        if: (.+)", line):
                step["if"] = m.group(1)
            elif line == "        env:":
                i += 1
                while i < len(lines) and re.match(r"^          \w+:", lines[i]):
                    key, _, value = lines[i].strip().partition(": ")
                    step["env"][key] = value
                    i += 1
                continue
            elif line.startswith("        run: |"):
                i += 1
                script = []
                while i < len(lines) and (lines[i].startswith("          ") or not lines[i].strip()):
                    script.append(lines[i][10:])
                    i += 1
                step["run"] = "\n".join(script)
                continue
            i += 1
        steps[name.strip()] = step
    return steps


def git(cwd: Path, *args: str, env: dict | None = None) -> str:
    result = subprocess.run(["git", *args], cwd=cwd, capture_output=True, text=True, env={**os.environ, **(env or {})})
    if result.returncode != 0:
        raise RuntimeError(f"git {' '.join(args)}: {result.stderr}")
    return result.stdout.strip()


def commit(repo: Path, content: str) -> str:
    (repo / PREFIX).mkdir(parents=True, exist_ok=True)
    (repo / PREFIX / "file.txt").write_text(content)
    git(repo, "add", "-A")
    git(repo, "commit", "-q", "-m", content, env={"GIT_AUTHOR_NAME": "t", "GIT_AUTHOR_EMAIL": "t@t", "GIT_COMMITTER_NAME": "t", "GIT_COMMITTER_EMAIL": "t@t"})
    return git(repo, "rev-parse", "HEAD")


class World:
    """A source repository with four commits (the third tagged v1) and a mirror holding the first split."""

    def __init__(self, root: Path) -> None:
        self.root = root
        root.mkdir(parents=True)
        self.mirrors = root / "mirrors"
        self.mirrors.mkdir()
        self.origin = root / "origin"
        self.origin.mkdir()
        git(self.origin, "init", "-q", "-b", "main")
        self.commits = [commit(self.origin, f"c{n}") for n in range(1, 5)]
        git(self.origin, "tag", "v1", self.commits[2])
        self.mirror = self.mirrors / "pkg.git"
        git(root, "init", "-q", "--bare", "-b", "main", str(self.mirror))
        first = git(self.origin, "subtree", "split", "--prefix", PREFIX, self.commits[0])
        git(self.origin, "push", "-q", str(self.mirror), f"{first}:refs/heads/main")
        self.runs = 0

    def split(self, commit_sha: str) -> str:
        return git(self.origin, "subtree", "split", "--prefix", PREFIX, commit_sha)

    def mirror_ref(self, ref: str) -> str:
        result = subprocess.run(["git", "rev-parse", "-q", "--verify", ref], cwd=self.mirror, capture_output=True, text=True)
        return result.stdout.strip()

    def run(self, at: int, tag: str | None = None, **extra: str) -> tuple[int, str]:
        """One workflow run of the split job at commit number `at` (1-based), on main or on a tag."""
        self.runs += 1
        work = self.root / f"run{self.runs}"
        git(self.root, "clone", "-q", str(self.origin), str(work))
        git(work, "checkout", "-q", "--detach", self.commits[at - 1])
        steps = parse_steps()
        outputs: dict[str, dict[str, str]] = {"target": {"repo": MIRROR, "push": "true", "owner": "Nebula-Suite", "name": "pkg"}, "suite": {"token": "T"}}
        github_output = work / ".git" / "gh-output"
        env = {
            **os.environ,
            "GITHUB_OUTPUT": str(github_output),
            "GITHUB_REPOSITORY": SOURCE,
            "GITHUB_REF": f"refs/tags/{tag}" if tag else "refs/heads/main",
            "GITHUB_REF_NAME": tag or "main",
            "GITHUB_RUN_ID": str(1000 + self.runs),
            "GITHUB_RUN_ATTEMPT": "1",
            "RUNNER_TEMP": str(work / ".git"),
            "LOCK_SLEEP": "0.05",
            "GIT_CONFIG_COUNT": "1",
            "GIT_CONFIG_KEY_0": f"url.{self.mirrors}/.insteadOf",
            "GIT_CONFIG_VALUE_0": "https://x-access-token:T@github.com/Nebula-Suite/",
            **extra,
        }
        matrix = {"name": "pkg", "prefix": PREFIX, "mirror": "pkg", "publish_workflows": "false"}
        log: list[str] = []

        def resolve(value: str) -> str:
            def expression(match: re.Match) -> str:
                expr = match.group(1).strip()
                if m := re.fullmatch(r"steps\.(\w+)\.outputs\.(\w+)", expr):
                    return outputs.get(m.group(1), {}).get(m.group(2), "")
                if m := re.fullmatch(r"matrix\.(\w+)", expr):
                    return matrix[m.group(1)]
                if expr == "github.repository":
                    return SOURCE
                if expr == "github.ref_type == 'tag'":
                    return "true" if tag else "false"
                return ""
            return re.sub(r"\$\{\{(.*?)\}\}", expression, value)

        def truth(condition: str | None) -> bool:
            if condition is None:
                return True
            bare = re.sub(r"(steps\.\w+\.outputs\.\w+)", r"${{ \1 }}", condition.replace("always() && ", ""))
            for part in resolve(bare).split("&&"):
                left, _, right = part.partition("==")
                if left.strip() != right.strip().strip("'"):
                    return False
            return True

        code = 0
        for name in STEPS:
            step = parse_steps_cached(steps, name)
            if not truth(step["if"]):
                continue
            github_output.touch()
            before = github_output.read_text()
            step_env = {**env, **{k: resolve(v) for k, v in step["env"].items()}}
            result = subprocess.run(["bash", "-c", step["run"]], cwd=work, capture_output=True, text=True, env=step_env)
            log.append(f"[{name}] rc={result.returncode}\n{result.stdout}{result.stderr}")
            new = github_output.read_text()[len(before):]
            outputs[step["id"] or name] = dict(line.split("=", 1) for line in new.splitlines() if "=" in line)
            if result.returncode != 0:
                code = result.returncode
                if name != "Unlock the mirror":
                    unlock = steps["Unlock the mirror"]
                    if outputs.get("lock", {}).get("held") == "true":
                        subprocess.run(["bash", "-c", unlock["run"]], cwd=work, capture_output=True, text=True,
                                       env={**env, **{k: resolve(v) for k, v in unlock["env"].items()}})
                    break
        return code, "\n".join(log)


def parse_steps_cached(steps: dict[str, dict], name: str) -> dict:
    for key, step in steps.items():
        if key == name or key.startswith(name):
            return step
    raise KeyError(name)


def overlapped(world: World, rng: random.Random) -> list[tuple[str, int, str]]:
    """Main at c2, tag v1 at c3, main at c4 in quick succession. The two main runs share a group, so queue."""
    results: list[tuple[str, int, str]] = []

    def main_runs() -> None:
        time.sleep(rng.uniform(0, 0.4))
        for at in (2, 4):
            code, log = world.run(at)
            results.append((f"main c{at}", code, log))

    def tag_run() -> None:
        time.sleep(rng.uniform(0, 0.4))
        code, log = world.run(3, tag="v1")
        results.append(("tag v1", code, log))

    threads = [threading.Thread(target=main_runs), threading.Thread(target=tag_run)]
    for t in threads:
        t.start()
    for t in threads:
        t.join()
    return results


def main() -> int:
    if subprocess.run(["git", "subtree"], capture_output=True).returncode == 1 and "usage" not in subprocess.run(["git", "subtree"], capture_output=True, text=True).stderr.lower():
        print("FAIL: git subtree is not available")
        return 1
    steps = parse_steps()
    for name in STEPS:
        expect(any(k.startswith(name) for k in steps), f"the workflow has no step named {name!r}")
    group = re.search(r"^  group: (.+)$", WORKFLOW.read_text(), re.MULTILINE)
    expect(group is not None and "github.ref" in group.group(1) and "github.repository" in group.group(1), "the concurrency group is per repository and ref")
    if failures:
        for problem in failures:
            print(f"FAIL: {problem}")
        return 1

    rng = random.Random(48)
    with tempfile.TemporaryDirectory() as tmp:
        base = Path(tmp)
        for trial in range(12):
            world = World(base / f"trial{trial}")
            results = overlapped(world, rng)
            for label, code, log in results:
                expect(code == 0, f"trial {trial}: {label} failed:\n{log}")
            expect(world.mirror_ref("refs/heads/main") == world.split(world.commits[3]), f"trial {trial}: mirror main is not the split of c4")
            expect(world.mirror_ref("refs/tags/v1") == world.split(world.commits[2]), f"trial {trial}: tag v1 did not land on the split of c3")
            expect(world.mirror_ref("refs/locks/split") == "", f"trial {trial}: lock left behind")

        world = World(base / "late-main")
        code, log = world.run(3, tag="v1")
        expect(code == 0, f"tag run failed:\n{log}")
        code, log = world.run(2)
        expect(code == 0 and "already ahead" in log, f"an older main run after a newer tag run must be a no-op, not a divergence:\n{log}")
        expect(world.mirror_ref("refs/heads/main") == world.split(world.commits[2]), "the older main run moved mirror main")

        world = World(base / "foreign")
        foreign = base / "foreign-work"
        git(base, "clone", "-q", str(world.mirror), str(foreign))
        (foreign / "x.txt").write_text("hand edit")
        git(foreign, "add", "-A")
        git(foreign, "commit", "-q", "-m", "hand edit", env={"GIT_AUTHOR_NAME": "t", "GIT_AUTHOR_EMAIL": "t@t", "GIT_COMMITTER_NAME": "t", "GIT_COMMITTER_EMAIL": "t@t"})
        git(foreign, "push", "-q", "origin", "HEAD:refs/heads/main")
        code, log = world.run(2)
        expect(code != 0 and "NOT an ancestor" in log, f"a commit only the mirror has must still fail:\n{log}")
        expect(world.mirror_ref("refs/locks/split") == "", "a failed run left its lock behind")

        world = World(base / "locked")
        holder = git(world.origin, "commit-tree", git(world.origin, "hash-object", "-t", "tree", "-w", "/dev/null"), "-m", "someone else")
        git(world.origin, "push", "-q", str(world.mirror), f"{holder}:refs/locks/split")
        code, log = world.run(2, LOCK_TRIES="3")
        expect(code != 0 and "stayed locked" in log, f"a fresh lock held by someone else must block, then fail loudly:\n{log}")
        expect(world.mirror_ref("refs/locks/split") == holder, "a run that never held the lock must not release another's")
        expect(world.mirror_ref("refs/heads/main") != world.split(world.commits[1]), "a blocked run pushed anyway")

        old = "2020-01-01T00:00:00"
        elsewhere = base / "elsewhere"
        elsewhere.mkdir()
        git(elsewhere, "init", "-q")
        stale = git(elsewhere, "commit-tree", git(elsewhere, "hash-object", "-t", "tree", "-w", "/dev/null"), "-m", "dead runner",
                    env={"GIT_AUTHOR_DATE": old, "GIT_COMMITTER_DATE": old})
        git(elsewhere, "push", "-q", "--force", str(world.mirror), f"{stale}:refs/locks/split")
        shim = base / "shim"
        shim.mkdir()
        real_git = shutil.which("git")
        (shim / "git").write_text(f'#!/bin/sh\nfor a in "$@"; do [ "$a" = fetch ] && exit 128; done\nexec {real_git} "$@"\n')
        (shim / "git").chmod(0o755)
        code, log = world.run(2, LOCK_TRIES="3", PATH=f"{shim}:{os.environ['PATH']}")
        expect(code != 0 and "taking it over" not in log, f"a lock whose age cannot be read must count as fresh:\n{log}")
        expect(world.mirror_ref("refs/locks/split") == stale, "a lock with an unreadable age was stolen")

        world = World(base / "refused")
        hook = world.mirror / "hooks" / "pre-receive"
        hook.write_text("#!/bin/sh\nwhile read old new ref; do case $ref in refs/locks/*) echo 'protected ref' >&2; exit 1;; esac; done\n")
        hook.chmod(0o755)
        started = time.time()
        code, log = world.run(2, LOCK_TRIES="500", LOCK_SLEEP="1")
        expect(code != 0 and "not contention" in log and "protected ref" in log, f"a refused lock push must fail with git's own text:\n{log}")
        expect(time.time() - started < 20, "a refused lock push was retried instead of failing at once")
        world = World(base / "locked-again")
        holder = git(world.origin, "commit-tree", git(world.origin, "hash-object", "-t", "tree", "-w", "/dev/null"), "-m", "someone else")
        git(world.origin, "push", "-q", str(world.mirror), f"{holder}:refs/locks/split")

        old = "2020-01-01T00:00:00"
        stale = git(world.origin, "commit-tree", git(world.origin, "hash-object", "-t", "tree", "-w", "/dev/null"), "-m", "dead runner",
                    env={"GIT_AUTHOR_DATE": old, "GIT_COMMITTER_DATE": old})
        git(world.origin, "push", "-q", "--force", str(world.mirror), f"{stale}:refs/locks/split")
        code, log = world.run(2)
        expect(code == 0 and "taking it over" in log, f"a stale lock must be taken over:\n{log}")
        expect(world.mirror_ref("refs/heads/main") == world.split(world.commits[1]), "the run that took over did not publish")
        expect(world.mirror_ref("refs/locks/split") == "", "the taken over lock was not released")

    for problem in failures:
        print(f"FAIL: {problem}")
    if not failures:
        print("ok: main, tag, main overlapped in 12 timings all land; stale, foreign and held locks behave")
    return 1 if failures else 0


if __name__ == "__main__":
    sys.exit(main())
