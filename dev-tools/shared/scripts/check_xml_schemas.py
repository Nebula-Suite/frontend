#!/usr/bin/env python3
"""Validate every module XML in the estate against the XSD it declares.

WHY THIS EXISTS

On 2026-08-06 an `acl.xml` shipped with a `title` of 54 characters. Magento's acl.xsd caps it at
50. Nothing in the twelve gates noticed: phpcs and phpstan do not read XML, `nebula:lint` validates
Nebula's own JSON definitions, `setup:di:compile` does not load the ACL, and the unit suite has no
reason to. Magento validates these files lazily, when something first needs them, so the failure
surfaced as a broken admin page in front of a person:

    Could not create an acl object: The XML in file ".../etc/acl.xml" is invalid

That is the whole family this script covers. A malformed `system.xml`, `di.xml`, `crontab.xml`,
`db_schema.xml`, `events.xml`, `routes.xml` or layout file is not a syntax error anyone's editor
shows, and not something any other gate reads. It is a page that throws the first time somebody
opens it, which on a badly chosen file is every page.

WHAT IT CHECKS

Every `*.xml` under a workspace package, against the schema the file itself names in
`xsi:noNamespaceSchemaLocation`. Files that declare no schema are reported as skipped rather than
passed, because "nothing to check" and "checked and fine" are different answers.

URNs are resolved the way Magento's own UrnResolver does. An unrecognised URN is an ERROR, not a
skip: a resolver that quietly ignored what it did not understand would report a clean run over
files it never opened, which is how a detector stops meaning anything.

Usage:  python3 scripts/check_xml_schemas.py [workspace-root]
Exit:   0 every file validates, 1 otherwise.
"""

from __future__ import annotations

import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_packages import estate_packages  # noqa: E402

sys.path.insert(0, str(Path(__file__).resolve().parent))

from nebula_paths import is_inside  # noqa: E402  (needs this directory on the path first)

NOT_A_PACKAGE = {'.git', 'node_modules', 'vendor', 'dev-tools'}

# `Test/Unit/_files` holds fixtures for the CRUD generator's own tests, several of which are
# DELIBERATELY invalid or reference a made-up schema, because that is what they exercise. Checking
# them would mean this script reporting a generator test as a broken module.
SKIP_DIRS = frozenset({
    'node_modules', 'vendor', '.git', 'dev-tools', 'Test/Unit/_files',
})

SCHEMA_ATTR = re.compile(
    r'xsi:noNamespaceSchemaLocation\s*=\s*["\']([^"\']+)["\']'
)


def camel_to_kebab(name: str) -> str:
    """`TwoFactorAuth` -> `two-factor-auth`, which is how Composer names Magento's packages."""
    return re.sub(r'(?<!^)(?=[A-Z])', '-', name).lower()


def resolve_urn(urn: str, magento_root: Path) -> Path | None:
    """Mirror of Magento\\Framework\\Config\\Dom\\UrnResolver::getRealPath()."""
    if urn.startswith('urn:magento:framework:'):
        return magento_root / 'vendor/magento/framework' / urn[len('urn:magento:framework:'):]

    if urn.startswith('urn:magento:framework-'):
        rest = urn[len('urn:magento:'):]
        package, _, path = rest.partition(':')
        return magento_root / 'vendor/magento' / package / path

    if urn.startswith('urn:magento:module:'):
        rest = urn[len('urn:magento:module:'):]
        module, _, path = rest.partition(':')
        vendor, _, name = module.partition('_')

        # A module in THIS workspace first. Magento's own resolver asks the ComponentRegistrar
        # where a module lives rather than assuming a Composer path, and the difference matters
        # here: every Nebula module is registered from `code/<Vendor>/<Module>/`, not from
        # `vendor/<vendor>/module-<name>/`. Guessing the Composer layout reported two packages as
        # declaring schemas that did not exist, when the schemas were sitting beside the files.
        # Two shapes, because a checkout can be a repository OR a monorepo of them. The second
        # glob was added on 2026-08-18, when nine Pro repositories became `nebula-pro/packages/*`
        # and every `urn:magento:module:Qoliber_*` in them stopped resolving — reported as "declares
        # a schema that does not exist" about schemas sitting beside the files that declare them.
        for pattern in (f'*/*/code/{vendor}/{name}', f'*/*/packages/*/code/{vendor}/{name}'):
            for workspace_module in (magento_root / 'package-source').glob(pattern):
                if (workspace_module / 'registration.php').is_file():
                    return workspace_module / path

        # The `src/` layout: a module sits at `<repo>/src/<dir>/` with its registration.php at the
        # module root, so the directory name says nothing and the registration is the only proof.
        registered = f"'{vendor}_{name}'"
        for registration in (magento_root / 'package-source').glob('*/*/src/*/registration.php'):
            if registered in registration.read_text(errors='replace'):
                return registration.parent / path

        package = magento_root / 'vendor' / vendor.lower() / f'module-{camel_to_kebab(name)}'

        # An install can link the package root here (a `nebula-src/` layout), which keeps its
        # modules under `code/<Vendor>/<Name>/` rather than at the root.
        linked_module = package / 'code' / vendor / name
        if (linked_module / 'registration.php').is_file():
            return linked_module / path

        return package / path

    if urn.startswith('urn:magento:setup:'):
        return magento_root / 'setup/src/Magento/Setup' / urn[len('urn:magento:setup:'):]

    return None


SCHEMA_LOCATION = re.compile(r'schemaLocation\s*=\s*["\']([^"\']+)["\']')


def materialise_schema(schema: Path, magento_root: Path, workdir: Path, seen: dict[Path, Path]) -> Path:
    """Copy an XSD into a temp tree with its URN includes rewritten to real paths.

    Magento's schemas include one another by URN, and xmllint has no idea what a URN is: pointed at
    an unmodified `di.xsd` it reports `failed to load external entity
    "urn:magento:framework:Data/etc/argument/types.xsd"` and validates nothing at all. Magento gets
    around this with a custom libxml entity loader, which is not reachable from the command line.

    So each schema is copied once, its `schemaLocation` URNs rewritten to absolute paths, and every
    schema it references materialised the same way. `seen` makes it idempotent and stops two
    schemas that include each other from recursing for ever.
    """
    schema = schema.resolve()
    if schema in seen:
        return seen[schema]

    target = workdir / f'{len(seen)}_{schema.name}'
    seen[schema] = target

    text = schema.read_text(errors='replace')
    replacements: list[tuple[str, str]] = []

    for location in set(SCHEMA_LOCATION.findall(text)):
        if location.startswith('urn:'):
            referenced = resolve_urn(location, magento_root)
        else:
            referenced = schema.parent / location

        if referenced is None or not referenced.is_file():
            continue

        replacements.append(
            (location, str(materialise_schema(referenced, magento_root, workdir, seen)))
        )

    for old, new in replacements:
        text = text.replace(f'"{old}"', f'"{new}"').replace(f"'{old}'", f'"{new}"')

    target.write_text(text)

    return target


def find_magento_root(start: Path) -> Path | None:
    """Walk up for a directory that IS a Magento install, rather than counting levels.

    This used to be `root.parent.parent`, and it only worked by accident: `root` defaulted to
    `Path(__file__).parents[2]`, which from `<pkg>/scripts/` is the directory HOLDING the packages,
    not the package. So `root` meant something different here than in every other check, two
    levels of coincidence cancelled out, and passing the documented argument — the package root —
    would have failed. Sharing the script through qoliber/nebula-dev-tools moved `__file__` into a
    vendor directory and turned that coincidence into an error, which is the useful kind of break.

    Same technique as bootstrap.php, for the same reason recorded there: a depth count is wrong the
    moment a checkout moves, and its symptom is a gate that answers for nobody.
    """
    directory = start.resolve()
    while directory != directory.parent:
        if (directory / 'vendor/magento/framework').is_dir() and (directory / 'app/etc').is_dir():
            return directory
        directory = directory.parent

    return None


def label_for(path: Path, root: Path) -> str:
    """A readable path for a file that may sit outside `root`'s own subtree.

    Since 2026-08-18 a sibling can be a monorepo, so a package under check lives at
    `../nebula-pro/packages/<name>/` — outside this root entirely. `relative_to()` raises there,
    which turned a finding into a traceback and lost the finding with it.
    """
    for base in (root, root.parent):
        try:
            return str(path.relative_to(base))
        except ValueError:
            continue

    return str(path)


def xml_files(package: Path) -> list[Path]:
    """Every XML file this package ships, skipping the directories it does not own.

    Extracted from `main`'s loop on 2026-09-19 so the exclusion can be asked a known-answer
    question. It could not be, before: the filter existed only inside a sixty-line loop that
    needs a Magento install to reach.
    """
    return [xml for xml in sorted(package.rglob('*.xml')) if not is_inside(xml, package, SKIP_DIRS)]


def main(root: Path) -> int:
    magento_root = find_magento_root(root)
    if magento_root is None:
        # Not a failure: every xsd this check validates against ships inside the Magento install,
        # so a checkout with none above it has nothing to resolve `urn:magento:...` with. It read
        # as an error until 2026-08-17, which made the gate suite unrunnable in the one place it
        # most needed to run — a bare clone of a single package, with nothing beside it.
        print('skip: no surrounding Magento install, so the declared schemas cannot be resolved.')
        return 0

    # The sibling packages to check: this package and everything beside it, which is the same
    # discovery check_composer_manifests.py and the `pro` phpunit suite use.
    packages = estate_packages(root)

    problems: list[str] = []
    checked = 0
    skipped = 0
    per_package: list[tuple[str, int, int]] = []

    workdir = Path(tempfile.mkdtemp(prefix='nebula-xsd-'))
    materialised: dict[Path, Path] = {}

    for package in packages:
        package_checked = 0
        package_skipped = 0

        for xml in xml_files(package):
            head = xml.read_text(errors='replace')[:2000]
            match = SCHEMA_ATTR.search(head)

            if match is None:
                package_skipped += 1
                continue

            location = match.group(1)

            if location.startswith('urn:'):
                schema = resolve_urn(location, magento_root)
                if schema is None:
                    problems.append(
                        f'  {label_for(xml, root)}: unrecognised schema URN "{location}". '
                        f'Teach resolve_urn() about it rather than letting the file go unchecked.'
                    )
                    continue
            else:
                schema = (xml.parent / location).resolve()

            if not schema.is_file():
                problems.append(
                    f'  {label_for(xml, root)}: declares a schema that does not exist '
                    f'({location}).'
                )
                continue

            usable = materialise_schema(schema, magento_root, workdir, materialised)

            result = subprocess.run(
                ['xmllint', '--noout', '--schema', str(usable), str(xml)],
                capture_output=True, text=True
            )
            package_checked += 1

            if result.returncode != 0:
                detail = result.stderr.strip().splitlines()
                detail = detail[0] if detail else 'validation failed'
                problems.append(f'  {label_for(xml, root)}: {detail}')

        checked += package_checked
        skipped += package_skipped
        per_package.append((package.name, package_checked, package_skipped))

    shutil.rmtree(workdir, ignore_errors=True)

    if problems:
        print('XML schema check FAILED:\n')
        for problem in problems:
            print(problem)
        print()
        print(
            'Magento validates these files the first time something needs them, so an invalid one '
            'is not a startup error: it is a page that throws when a person opens it.'
        )
        return 1

    print(f'{"package":<38} {"validated":>9} {"no schema":>10}')
    for name, package_checked, package_skipped in per_package:
        print(f'{name:<38} {package_checked:>9} {package_skipped:>10}')
    print()
    print(f'Every declared XML schema validates. {checked} file(s) checked, {skipped} declared none.')

    return 0


if __name__ == '__main__':
    # cwd, not a path relative to this file: the script ships in qoliber/nebula-dev-tools now, so
    # `__file__` points into the consumer's vendor directory rather than at anything to analyse.
    sys.exit(main(Path(sys.argv[1] if len(sys.argv) > 1 else Path.cwd())))
