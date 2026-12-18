#!/usr/bin/env python3
"""The gate bootstrap registers the checkout loudly and correctly on known layouts.

WHY THIS EXISTS

`bootstrap.php` registered a checkout's module namespaces with one glob, `code/*/*`, which
matches Nebula-Admin's layout and nothing else. From a `nebula-pro` checkout it registered
zero namespaces and said nothing, so every class fell through to the install's autoloader,
which under path repositories is the shared checkout on whatever branch it holds. A green
suite from a worktree had tested somebody else's code (nebula-dev-tools#6, demonstrated as a
false verification on nebula-pro#35 and as 256 plausible errors during a rename window).

Nothing caught it, because nothing ever asked the bootstrap a question whose answer was known.
Same lesson as `selftest_a11y.py` and `selftest_manifests.py`, applied to the file every PHP
gate loads first.

WHAT IT ASSERTS

The discovery helpers against fixture trees in both layouts and in neither; the fall-through
provenance against a fake install whose vendor/qoliber entries symlink into fake repositories
with known HEADs; and the bootstrap end to end against a fake install: zero registrations
refuse loudly and name NEBULA_CHECKOUT_ROOT, a populated checkout registers and says from
where, an explicit NEBULA_CHECKOUT_ROOT wins over the working directory, an invalid one
refuses, and a checkout with no install above it still refuses the way it always did,
naming NEBULA_MAGENTO_ROOT as unset and, under GITHUB_ACTIONS, saying the path belongs in
the runner's own .env because the runner machines do not share a home directory.
NEBULA_MAGENTO_ROOT the same way for the install half: set and valid it is used without
walking (the bare-CI-checkout case), set and invalid it refuses naming the path even when
the walk WOULD have found an install, and unset the walk is unchanged. Every run states
which host and PHP answered, so drift between same-labelled runners shows in output.

Fixtures rather than real repositories on purpose. A real tree pinned here would fail the day
someone improves it, which trains people to edit the expectation.

Usage:  python3 scripts/selftest_bootstrap.py
Exit:   0 when the bootstrap answers as documented, 1 otherwise.
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

REPO = Path(__file__).resolve().parent.parent
BOOTSTRAP = REPO / "bootstrap.php"
FUNCTIONS = REPO / "bootstrap-functions.php"

failures: list[str] = []
cases = 0


def expect(what: str, got: object, want: object) -> None:
    global cases
    cases += 1
    if got != want:
        failures.append(f"{what}: expected {want!r}, got {got!r}")


def php_functions(expression: str) -> object:
    """Evaluate one expression with bootstrap-functions.php loaded, returned as JSON."""
    code = f'require "{FUNCTIONS}"; echo json_encode({expression});'
    run = subprocess.run(
        ["php", "-r", code], capture_output=True, text=True, check=False
    )

    if run.returncode != 0:
        failures.append(f"php -r failed for {expression}: {run.stderr.strip()}")
        return None

    return json.loads(run.stdout)


def run_bootstrap(cwd: Path, env_extra: dict[str, str] | None = None) -> subprocess.CompletedProcess[str]:
    env = os.environ.copy()
    env.pop("NEBULA_CHECKOUT_ROOT", None)
    env.pop("NEBULA_MAGENTO_ROOT", None)
    # GITHUB_ACTIONS too, or this selftest asserts one thing on a laptop and another
    # under the CI that runs it — the bootstrap branches on it. A case must state its
    # own environment rather than inherit the runner's.
    env.pop("GITHUB_ACTIONS", None)
    env.update(env_extra or {})

    return subprocess.run(
        ["php", str(BOOTSTRAP)],
        capture_output=True,
        text=True,
        check=False,
        cwd=cwd,
        env=env,
    )


# A fake install: enough for the walk-up (vendor/autoload.php beside app/etc) and a
# ClassLoader stub for the registration path, since the fixture has no real Composer.
AUTOLOAD_STUB = (
    "<?php\n"
    "namespace Composer\\Autoload;\n"
    "class ClassLoader {\n"
    "    public function addPsr4($prefix, $path) {}\n"
    "    public function register($prepend = false) {}\n"
    "}\n"
)


def make_install(root: Path) -> None:
    (root / "vendor").mkdir(parents=True)
    (root / "app/etc").mkdir(parents=True)
    (root / "vendor/autoload.php").write_text(AUTOLOAD_STUB)


def make_repo(root: Path, head: str) -> None:
    (root / ".git").mkdir(parents=True)
    (root / ".git/HEAD").write_text(head)


if shutil.which("php") is None:
    print("bootstrap selftest FAILED:\n\nphp is not on PATH.", file=sys.stderr)
    sys.exit(1)


with tempfile.TemporaryDirectory() as tmp:
    # Resolved, because getcwd() and realpath() in PHP answer /private/var where
    # mkdtemp says /var on macOS, and the assertions compare printed paths.
    base = Path(tmp).resolve()

    # Discovery: both layouts, together, and neither.
    admin = base / "admin"
    (admin / "code/Qoliber/One").mkdir(parents=True)
    (admin / "code/Siteation/Two").mkdir(parents=True)
    got = php_functions(f'nebula_bootstrap_module_dirs("{admin}")')
    expect("admin layout finds code/*/*", got, sorted([
        str(admin / "code/Qoliber/One"), str(admin / "code/Siteation/Two"),
    ]))

    pro = base / "pro"
    (pro / "packages/module-a/code/Qoliber/ModA").mkdir(parents=True)
    got = php_functions(f'nebula_bootstrap_module_dirs("{pro}")')
    expect("pro layout finds packages/*/code/*/*", got, [
        str(pro / "packages/module-a/code/Qoliber/ModA"),
    ])

    both = base / "both"
    (both / "code/Qoliber/Direct").mkdir(parents=True)
    (both / "packages/p/code/Qoliber/Nested").mkdir(parents=True)
    got = php_functions(f'nebula_bootstrap_module_dirs("{both}")')
    expect("both layouts merge", got, sorted([
        str(both / "code/Qoliber/Direct"), str(both / "packages/p/code/Qoliber/Nested"),
    ]))

    empty = base / "empty"
    empty.mkdir()
    expect("no layout finds nothing", php_functions(f'nebula_bootstrap_module_dirs("{empty}")'), [])

    # A file where a module directory would be must not register (GLOB_ONLYDIR).
    filey = base / "filey"
    (filey / "code/Qoliber").mkdir(parents=True)
    (filey / "code/Qoliber/NotADir").write_text("")
    expect("a file is not a module", php_functions(f'nebula_bootstrap_module_dirs("{filey}")'), [])

    # Fall-through provenance: symlinked vendor entries name their repository and HEAD.
    install = base / "install"
    make_install(install)
    repo_branch = base / "repos/on-branch"
    make_repo(repo_branch, "ref: refs/heads/feat/rename\n")
    (repo_branch / "packages/pkg-a").mkdir(parents=True)
    repo_detached = base / "repos/detached"
    make_repo(repo_detached, "0123456789abcdef0123456789abcdef01234567\n")
    (install / "vendor/qoliber").mkdir()
    (install / "vendor/qoliber/pkg-a").symlink_to(repo_branch / "packages/pkg-a")
    (install / "vendor/qoliber/pkg-b").symlink_to(repo_detached)
    (install / "vendor/qoliber/mirrored").mkdir()

    got = php_functions(f'nebula_bootstrap_fallthrough_targets("{install}")')
    expect("symlinks resolve to repositories with HEADs", got, {
        str(repo_branch): "feat/rename",
        str(repo_detached): "0123456789ab (detached)",
    })

    no_links = base / "install-mirrored"
    make_install(no_links)
    (no_links / "vendor/qoliber/pkg").mkdir(parents=True)
    # An empty PHP array JSON-encodes as a list, not an object.
    expect(
        "a mirrored vendor tree names no fall-through repositories",
        php_functions(f'nebula_bootstrap_fallthrough_targets("{no_links}")'),
        [],
    )

    # A linked worktree's .git is a pointer file, not a directory.
    worktree = base / "repos/worktree"
    worktree.mkdir(parents=True)
    gitdir = base / "repos/gitdir-store"
    gitdir.mkdir(parents=True)
    (gitdir / "HEAD").write_text("ref: refs/heads/lane/branch\n")
    (worktree / ".git").write_text(f"gitdir: {gitdir}\n")
    expect(
        "a worktree's gitdir pointer is followed",
        php_functions(f'nebula_bootstrap_head("{worktree}")'),
        "lane/branch",
    )

    # End to end: zero registrations refuse loudly and point at the remedy.
    consumer_empty = install / "package-source/x/consumer-empty"
    consumer_empty.mkdir(parents=True)
    run = run_bootstrap(consumer_empty)
    expect("zero namespaces exits 1", run.returncode, 1)
    expect(
        "zero namespaces says so",
        "registered 0 module namespaces from " + str(consumer_empty) in run.stderr,
        True,
    )
    expect("zero namespaces names the remedy", "NEBULA_CHECKOUT_ROOT" in run.stderr, True)
    expect(
        "zero namespaces names where classes would have come from",
        str(install) + "/vendor" in run.stderr,
        True,
    )

    # End to end: a populated checkout registers and states its provenance.
    consumer = install / "package-source/x/consumer"
    (consumer / "packages/mod/code/Qoliber/Thing").mkdir(parents=True)
    run = run_bootstrap(consumer)
    expect("a populated checkout exits 0", run.returncode, 0)
    expect(
        "the count and the root are stated",
        "registered 1 module namespace(s) from " + str(consumer) in run.stderr,
        True,
    )
    expect(
        "the install is stated",
        "Magento autoloader from " + str(install) + "/vendor/autoload.php" in run.stderr,
        True,
    )
    expect(
        "the fall-through repositories are stated",
        "resolve via " + str(install) + "/vendor to " in run.stderr
        and "feat/rename" in run.stderr,
        True,
    )

    # End to end: NEBULA_CHECKOUT_ROOT wins over the working directory.
    run = run_bootstrap(install, {"NEBULA_CHECKOUT_ROOT": str(consumer)})
    expect("an explicit checkout root registers from there", run.returncode, 0)
    expect(
        "the explicit root is the stated provenance",
        "registered 1 module namespace(s) from " + str(consumer) in run.stderr,
        True,
    )

    run = run_bootstrap(install, {"NEBULA_CHECKOUT_ROOT": str(base / "no-such-dir")})
    expect("an invalid checkout root refuses", run.returncode, 1)
    expect("an invalid checkout root is named", "no-such-dir" in run.stderr, True)

    # End to end: no install above either start still refuses the way it always did.
    stranded = base / "stranded"
    (stranded / "code/Qoliber/Thing").mkdir(parents=True)
    run = run_bootstrap(stranded)
    expect("no install refuses", run.returncode, 1)
    expect("no install says so", "no Magento install found" in run.stderr, True)

    # The two ways that refusal is reached read differently. Unset means the walk was
    # the only candidate; set-but-wrong is named above and must NOT claim to be unset,
    # or the reader is sent to configure a variable that is already configured.
    expect(
        "an unset override is named as the reason",
        "NEBULA_MAGENTO_ROOT is not set" in run.stderr,
        True,
    )
    expect(
        "the .env instruction is not given outside CI",
        ".env" in run.stderr,
        False,
    )

    # In CI the same refusal names where the path belongs. A workflow cannot carry one
    # literal path for runners that do not share a home directory, which is how
    # Nebula-Admin#182 came to set $HOME/ci-magento and resolve it on neither machine.
    run = run_bootstrap(stranded, {"GITHUB_ACTIONS": "true"})
    expect("no install refuses in CI too", run.returncode, 1)
    expect(
        "CI is told the path belongs in the runner's .env",
        "NEBULA_MAGENTO_ROOT=<path>" in run.stderr and ".env" in run.stderr,
        True,
    )

    # End to end: NEBULA_MAGENTO_ROOT names the install a stranded checkout cannot
    # walk to — the bare CI checkout's exact position.
    run = run_bootstrap(stranded, {"NEBULA_MAGENTO_ROOT": str(install)})
    expect("a named install rescues a stranded checkout", run.returncode, 0)
    expect(
        "the named install is the loaded one",
        "Magento autoloader from " + str(install) + "/vendor/autoload.php" in run.stderr,
        True,
    )
    expect(
        "host and php are stated",
        "Nebula bootstrap: on " in run.stderr and ", php " in run.stderr
        and ", Magento root " + str(install) in run.stderr,
        True,
    )

    # End to end: a wrong NEBULA_MAGENTO_ROOT refuses even where the walk would
    # have found an install. Falling through would measure a root nobody chose.
    not_an_install = base / "not-an-install"
    not_an_install.mkdir()
    run = run_bootstrap(consumer, {"NEBULA_MAGENTO_ROOT": str(not_an_install)})
    expect("a wrong install root refuses", run.returncode, 1)
    expect("the wrong path is named", str(not_an_install) in run.stderr, True)
    expect(
        "a set-but-wrong path is not reported as unset",
        "is not set" in run.stderr,
        False,
    )
    expect(
        "the walk was not tried as a fallback",
        "Magento autoloader from" in run.stderr,
        False,
    )

    # End to end: a missing path refuses the same way.
    run = run_bootstrap(consumer, {"NEBULA_MAGENTO_ROOT": str(base / "gone")})
    expect("a missing install root refuses", run.returncode, 1)
    expect("the missing path is named", "gone" in run.stderr, True)


if failures:
    print("bootstrap selftest FAILED:\n", file=sys.stderr)
    print("\n".join(failures), file=sys.stderr)
    sys.exit(1)

print(f"bootstrap selftest: {cases} known-answer case(s) agree with the bootstrap.")
sys.exit(0)
