#!/usr/bin/env python3
"""OKF bundle validator for the Nebula knowledge base.

Checks the docs/ai/knowledge bundle against the OKF v0.1 frontmatter contract
(as used by the okf-knowledge skill):

  - every doc has YAML frontmatter with a non-empty `type`   (STRICT — fails)
  - recommended fields present: title, tags, timestamp, resource   (warns)
  - relative markdown links resolve to real files                  (fails)
    (a link starting with `/` is relative to the bundle root)
  - every doc is reachable from index.md                           (warns: orphan)
  - `resource:` paths (when given) exist on disk                   (warns: stale)

No third-party deps: frontmatter is parsed by hand so this runs on any python3.

Usage:
    python3 scripts/okf_validate.py docs/ai/knowledge
Exit code is non-zero if any STRICT check fails.
"""
import os
import re
import sys

RECOMMENDED = ("title", "tags", "timestamp", "resource")
LINK_RE = re.compile(r"\[[^\]]*\]\(([^)]+)\)")


def parse_frontmatter(text):
    """Return (dict, body). Minimal YAML: `key: value` and `key: [a, b]`."""
    if not text.startswith("---"):
        return {}, text
    end = text.find("\n---", 3)
    if end == -1:
        return {}, text
    block = text[3:end].strip("\n")
    body = text[end + 4:]
    fm = {}
    for line in block.splitlines():
        if not line.strip() or line.lstrip().startswith("#"):
            continue
        if ":" not in line:
            continue
        key, _, val = line.partition(":")
        fm[key.strip()] = val.strip()
    return fm, body


def resource_root():
    """Repo root = two levels up from docs/ai/knowledge, i.e. the package root."""
    # Resolved relative to CWD; resource: paths are package-root-relative.
    return os.getcwd()


def link_dest(root, doc, target):
    """Path a link target points at: `/x` from the bundle root, anything else from the doc."""
    if target.startswith("/"):
        return os.path.join(root, target.lstrip("/"))
    return os.path.join(os.path.dirname(doc), target)


def main(root):
    if not os.path.isdir(root):
        print(f"error: not a directory: {root}")
        return 2

    docs = []
    for dirpath, _, files in os.walk(root):
        for f in files:
            if f.endswith(".md"):
                docs.append(os.path.join(dirpath, f))
    docs.sort()

    errors, warnings = [], []
    reachable = set()

    # Build reachability from index.md by following relative links transitively.
    index = os.path.join(root, "index.md")
    if not os.path.exists(index):
        errors.append(f"missing entry map: {index}")
    else:
        stack = [index]
        reachable.add(os.path.realpath(index))
        while stack:
            cur = stack.pop()
            try:
                txt = open(cur, encoding="utf-8").read()
            except OSError:
                continue
            for m in LINK_RE.finditer(txt):
                target = m.group(1).split("#")[0].strip()
                if not target or target.startswith(("http://", "https://", "mailto:")):
                    continue
                dest = os.path.realpath(link_dest(root, cur, target))
                if dest.endswith(".md") and os.path.exists(dest) and dest not in reachable:
                    reachable.add(dest)
                    stack.append(dest)

    pkg_root = resource_root()
    for path in docs:
        rel = os.path.relpath(path, root)
        text = open(path, encoding="utf-8").read()
        fm, _ = parse_frontmatter(text)

        if not fm.get("type"):
            errors.append(f"{rel}: missing non-empty `type` frontmatter")
        for field in RECOMMENDED:
            if not fm.get(field):
                warnings.append(f"{rel}: missing recommended `{field}`")

        # `docs-repo:` names a file in the separate development docs repository, where the development
        # paper trail moved. It is not a path in this checkout and cannot be
        # verified from here, so it is accepted rather than reported as stale. The alternative
        # was repointing those `resource:` fields at something local, which would have made the
        # frontmatter lie to keep a check quiet.
        res = fm.get("resource")
        if res and not res.startswith("docs-repo:") and not os.path.exists(os.path.join(pkg_root, res)):
            warnings.append(f"{rel}: resource path does not exist: {res}")

        # Link integrity for every doc.
        for m in LINK_RE.finditer(text):
            target = m.group(1).split("#")[0].strip()
            if not target or target.startswith(("http://", "https://", "mailto:")):
                continue
            dest = link_dest(root, path, target)
            if not os.path.exists(dest):
                errors.append(f"{rel}: broken link -> {target}")

        if os.path.realpath(path) not in reachable and rel != "index.md":
            warnings.append(f"{rel}: orphan (not reachable from index.md)")

    print(f"OKF bundle: {root}")
    print(f"  {len(docs)} docs scanned")
    for w in warnings:
        print(f"  WARN  {w}")
    for e in errors:
        print(f"  FAIL  {e}")
    print(f"  {len(errors)} error(s), {len(warnings)} warning(s)")
    return 1 if errors else 0


if __name__ == "__main__":
    target = sys.argv[1] if len(sys.argv) > 1 else "docs/ai/knowledge"
    sys.exit(main(target))
