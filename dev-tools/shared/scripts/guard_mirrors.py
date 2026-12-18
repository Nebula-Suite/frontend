#!/usr/bin/env python3
"""Make every split mirror refuse direct work: issues off, new pull requests closed with a pointer.

WHY THIS EXISTS

A split mirror is generated. The next split fast-forwards it from the source repository, so
anything committed to the mirror by hand either blocks that push or is lost, and an issue or pull
request filed there is read by nobody who can act on it. The mirrors look like ordinary
repositories, so people file against them (#45).

WHAT IT DOES, PER MIRROR

  1. turns issues off (`has_issues=false`);
  2. closes every open pull request with a comment naming the source repository and folder.

GitHub cannot disable pull requests on a repository, so closing is the guard. Run it on a schedule
(.github/workflows/guard-mirrors.yml) and a pull request lives for at most one interval.

The README line is deliberately not here: it must arrive through the split, as a commit in the
source folder, or the next split would be rejected as diverged.

WHERE THE MIRRORS COME FROM

The source repositories, read through the GitHub API, so no checkout is needed: `dev-tools/splits.json`
in nebula-admin, nebula-storefront, nebula-pro and nebula-sample (`repo` per prefix), the one list the
shared split workflow publishes from. nebula-demos publishes no mirrors.

Dry run is the default and makes only GET requests. `--apply` changes the mirrors.

Usage:
    python3 scripts/guard_mirrors.py [--apply]

A target is refused, before any write, when its owner is not Nebula-Suite, when it is one of the four
sources, or when it carries a dev-tools/splits.json. A source whose splits.json is broken is skipped
alone; any failure on one mirror is reported and the rest are still guarded.

Exit: 0 when every mirror was inspected (and changed, with --apply), 1 when anything was refused,
skipped or failed, after all the others were handled.
"""

from __future__ import annotations

import argparse
import base64
import json
import re
import subprocess
import sys
import time
from collections.abc import Callable
from dataclasses import dataclass, field

SOURCES = (
    "Nebula-Suite/nebula-admin",
    "Nebula-Suite/nebula-storefront",
    "Nebula-Suite/nebula-pro",
    "Nebula-Suite/nebula-sample",
)
SPLITS_PATH = "dev-tools/splits.json"
ORG = "Nebula-Suite"

Gh = Callable[..., object]


class GhError(RuntimeError):
    """A GitHub API call that did not succeed, with the status when there was one."""

    def __init__(self, message: str, status: int | None = None) -> None:
        super().__init__(message)
        self.status = status


ATTEMPTS = 3


def gh_api(method: str, path: str, **fields: str | bool) -> object:
    """Call the GitHub API through gh, retrying reads on network errors and 5xx.

    Returns the decoded JSON (None for an empty body). Writes and 4xx answers are never retried.

    :param method: HTTP verb.
    :param path: API path without the host.
    :param fields: Form fields; strings go as text (-f), booleans as JSON booleans (-F).
    :raises GhError: when gh exits non-zero; `status` is parsed from "HTTP 404" when present.
    """
    command = ["gh", "api", "-X", method, path, "--paginate"] if method == "GET" else ["gh", "api", "-X", method, path]
    for key, value in fields.items():
        command += ["-f", f"{key}={value}"] if isinstance(value, str) else ["-F", f"{key}={str(value).lower()}"]
    attempts = ATTEMPTS if method == "GET" else 1
    for attempt in range(1, attempts + 1):
        try:
            result = subprocess.run(command, capture_output=True, text=True, timeout=120)
            error = None
        except subprocess.TimeoutExpired:
            result, error = None, GhError("gh timed out")
        if result is not None and result.returncode != 0:
            match = re.search(r"HTTP (\d{3})", result.stderr)
            error = GhError(result.stderr.strip() or "gh failed", int(match.group(1)) if match else None)
        if error is None:
            break
        transient = error.status is None or error.status >= 500
        if not transient or attempt == attempts:
            raise error
        time.sleep(5 * attempt)
    text = result.stdout.strip()
    if not text:
        return None
    # --paginate prints one JSON document per page, back to back.
    decoder, pages, position = json.JSONDecoder(), [], 0
    while position < len(text):
        page, position = decoder.raw_decode(text, position)
        pages.append(page)
        while position < len(text) and text[position].isspace():
            position += 1
    if len(pages) > 1 and all(isinstance(page, list) for page in pages):
        return [item for page in pages for item in page]
    return pages[0]


@dataclass(frozen=True)
class Mirror:
    repo: str
    source: str
    folder: str


@dataclass
class Plan:
    mirror: Mirror
    state: str
    actions: list[str] = field(default_factory=list)
    open_pulls: list[int] = field(default_factory=list)
    reason: str = ""


def file_text(gh: Gh, repo: str, path: str) -> str:
    """Return a file of a repository's default branch, decoded.

    :param gh: API caller.
    :param repo: owner/name.
    :param path: path inside the repository.
    """
    data = gh("GET", f"repos/{repo}/contents/{path}")
    assert isinstance(data, dict)
    return base64.b64decode(data["content"]).decode()


def mirrors_from_splits(text: str, source: str) -> list[Mirror]:
    """Read the mirrors out of a `dev-tools/splits.json`.

    :param text: the file's JSON.
    :param source: owner/name of the repository the file came from.
    :raises ValueError: when the file has no non-empty `splits` list or an entry lacks `prefix` or `repo`,
        which would otherwise read as "no mirrors".
    """
    try:
        entries = json.loads(text)["splits"]
    except (ValueError, KeyError, TypeError) as error:
        raise ValueError(f"no splits list in {SPLITS_PATH} of {source}") from error
    if not isinstance(entries, list) or not entries:
        raise ValueError(f"no splits list in {SPLITS_PATH} of {source}")
    for entry in entries:
        if not isinstance(entry, dict) or not entry.get("prefix") or not entry.get("repo"):
            raise ValueError(f"a split in {SPLITS_PATH} of {source} lacks prefix or repo: {entry!r}")
    return [Mirror(entry["repo"], source, entry["prefix"]) for entry in entries]


def collect_mirrors(gh: Gh) -> tuple[list[Mirror], list[str]]:
    """Every mirror of every source repository, each named once, and what could not be read.

    A source whose splits.json is unreadable or broken is skipped on its own, so one bad file never
    stops the guard on the other sources' mirrors. A mirror claimed twice is kept for its first source.

    :param gh: API caller.
    :returns: the mirrors and one error line per source or claim that was skipped.
    """
    found: list[Mirror] = []
    errors: list[str] = []
    seen: dict[str, Mirror] = {}
    for source in SOURCES:
        try:
            mirrors = mirrors_from_splits(file_text(gh, source, SPLITS_PATH), source)
        except (ValueError, GhError, KeyError) as error:
            errors.append(f"{source}  SKIPPED  {SPLITS_PATH} unreadable: {error}")
            continue
        for mirror in mirrors:
            if mirror.repo.lower() in seen:
                errors.append(f"{mirror.repo}  SKIPPED  listed by {seen[mirror.repo.lower()].source} and {mirror.source}")
                continue
            seen[mirror.repo.lower()] = mirror
            found.append(mirror)
    return found, errors


def refusal(mirror: Mirror) -> str | None:
    """Why a target must never be written to, decided before any request.

    The guard holds write rights on every repository the App is installed on, so a mistyped or
    hostile entry in a splits.json must not become a target.

    :param mirror: the mirror to check.
    :returns: the reason, or None when the name is acceptable.
    """
    owner, _, name = mirror.repo.partition("/")
    if owner != ORG or not re.fullmatch(r"[A-Za-z0-9._-]+", name):
        return f"owner is not {ORG}"
    if mirror.repo.lower() in {source.lower() for source in SOURCES}:
        return "it is a source repository"
    return None


def pointer(mirror: Mirror) -> str:
    """The comment left on a closed pull request."""
    return (
        f"This repository is a read-only mirror, generated from `{mirror.folder}` in "
        f"https://github.com/{mirror.source}. The next split overwrites anything changed here, so "
        f"pull requests are not accepted. Please open this change against "
        f"https://github.com/{mirror.source} instead. Closing automatically."
    )


def plan_mirror(gh: Gh, mirror: Mirror) -> Plan:
    """Inspect one mirror and list what the guard would change.

    :param gh: API caller.
    :param mirror: the mirror to inspect.
    """
    reason = refusal(mirror)
    if reason:
        return Plan(mirror, "refused", reason=reason)
    try:
        gh("GET", f"repos/{mirror.repo}/contents/{SPLITS_PATH}")
        return Plan(mirror, "refused", reason=f"it carries a {SPLITS_PATH}, so it is a source")
    except GhError as error:
        if error.status != 404:
            return Plan(mirror, "refused", reason=f"could not rule out a source: {error}")
    try:
        info = gh("GET", f"repos/{mirror.repo}")
    except GhError as error:
        if error.status == 404:
            return Plan(mirror, "missing")
        raise
    assert isinstance(info, dict)
    if info.get("archived"):
        return Plan(mirror, "archived")
    plan = Plan(mirror, "ok")
    if info.get("has_issues"):
        plan.actions.append("issues off")
    pulls = gh("GET", f"repos/{mirror.repo}/pulls?state=open&per_page=100")
    assert isinstance(pulls, list)
    plan.open_pulls = [int(pull["number"]) for pull in pulls]
    plan.actions += [f"close PR #{number}" for number in plan.open_pulls]
    return plan


def apply_plan(gh: Gh, plan: Plan) -> None:
    """Make the changes a plan lists.

    :param gh: API caller.
    :param plan: a plan from plan_mirror.
    """
    repo = plan.mirror.repo
    if "issues off" in plan.actions:
        gh("PATCH", f"repos/{repo}", has_issues=False)
    for number in plan.open_pulls:
        gh("POST", f"repos/{repo}/issues/{number}/comments", body=pointer(plan.mirror))
        gh("PATCH", f"repos/{repo}/pulls/{number}", state="closed")


def run(gh: Gh, apply: bool, out=sys.stdout) -> int:
    """Guard every mirror and print one block per mirror.

    :param gh: API caller.
    :param apply: change the mirrors when True, otherwise only report.
    :param out: where to print.
    :returns: process exit code.
    """
    mirrors, errors = collect_mirrors(gh)
    print(f"{'APPLY' if apply else 'DRY RUN'}: {len(mirrors)} mirror(s)", file=out)
    failed = len(errors)
    for line in errors:
        print(line, file=out)
    for mirror in mirrors:
        try:
            plan = plan_mirror(gh, mirror)
            if apply and plan.actions and plan.state == "ok":
                apply_plan(gh, plan)
        except Exception as error:  # one broken mirror must not stop the others
            failed += 1
            print(f"{mirror.repo}  FAILED  {error}", file=out)
            continue
        if plan.state == "refused":
            failed += 1
            print(f"{mirror.repo}  REFUSED  {plan.reason} ({mirror.source} {mirror.folder})", file=out)
        elif plan.state != "ok":
            print(f"{mirror.repo}  {plan.state.upper()}  nothing to do ({mirror.source} {mirror.folder})", file=out)
        elif plan.actions:
            verb = "done" if apply else "would"
            print(f"{mirror.repo}  {verb}: {', '.join(plan.actions)}  ({mirror.source} {mirror.folder})", file=out)
        else:
            print(f"{mirror.repo}  already guarded  ({mirror.source} {mirror.folder})", file=out)
    return 1 if failed else 0


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("--apply", action="store_true", help="change the mirrors; the default only reads")
    args = parser.parse_args()
    return run(gh_api, args.apply)


if __name__ == "__main__":
    sys.exit(main())
