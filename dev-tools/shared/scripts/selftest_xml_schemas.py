#!/usr/bin/env python3
"""The xml-schemas URN resolver finds a module's schema in every install layout.

WHY THIS EXISTS

`resolve_urn` looked for a module outside the workspace at `vendor/<vendor>/module-<name>/`. An
install that links `vendor/nebula/module-dashboard` to a package root (a `nebula-src/` layout) keeps
the module under `code/<Vendor>/<Name>/` inside it, so every Pro module reported "declares a schema
that does not exist" although the xsd was there. This builds both layouts and asks where the schema
is.

Usage:  python3 scripts/selftest_xml_schemas.py
Exit:   0 every case resolves as expected, 1 otherwise.
"""

from __future__ import annotations

import sys
import tempfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from check_xml_schemas import resolve_urn  # noqa: E402

URN = 'urn:magento:module:Nebula_Dashboard:etc/widget.xsd'

failures: list[str] = []


def touch(path: Path) -> Path:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text('x')
    return path


def expect(label: str, got: Path | None, want: Path) -> None:
    if got is None or got.resolve() != want.resolve():
        failures.append(f'  {label}: wanted {want}, got {got}')


def magento_root() -> Path:
    return Path(tempfile.mkdtemp(prefix='xsd-selftest-'))


root = magento_root()
touch(root / 'vendor/nebula/module-dashboard/code/Nebula/Dashboard/registration.php')
xsd = touch(root / 'vendor/nebula/module-dashboard/code/Nebula/Dashboard/etc/widget.xsd')
expect('linked package keeps modules under code/<Vendor>/<Name>', resolve_urn(URN, root), xsd)

root = magento_root()
xsd = touch(root / 'vendor/nebula/module-dashboard/etc/widget.xsd')
expect('a package that is the module itself still resolves', resolve_urn(URN, root), xsd)

root = magento_root()
touch(root / 'vendor/nebula/module-dashboard/etc/widget.xsd')
touch(root / 'vendor/nebula/module-dashboard/code/Nebula/Dashboard/registration.php')
nested = touch(root / 'vendor/nebula/module-dashboard/code/Nebula/Dashboard/etc/widget.xsd')
expect('code/<Vendor>/<Name> wins over the package root', resolve_urn(URN, root), nested)

root = magento_root()
expect('nothing installed falls back to the composer path', resolve_urn(URN, root),
       root / 'vendor/nebula/module-dashboard/etc/widget.xsd')

root = magento_root()
src = root / 'package-source/siteation/Nebula-Dashboard/src'
touch(src / 'module-nebula-other/registration.php').write_text("register('Nebula_Other')")
touch(src / 'module-nebula-other/etc/widget.xsd')
touch(src / 'module-dashboard-core/registration.php').write_text("register('Nebula_Dashboard')")
xsd = touch(src / 'module-dashboard-core/etc/widget.xsd')
expect('src/<dir>/ is found by the module its registration.php registers', resolve_urn(URN, root), xsd)

if failures:
    print('xml-schemas selftest FAILED:\n', file=sys.stderr)
    print('\n'.join(failures), file=sys.stderr)
    sys.exit(1)

print('xml-schemas selftest: 5 case(s), every layout resolves.')
