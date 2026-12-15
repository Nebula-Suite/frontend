# Fixtures

Modules that exist to prove a contract on a real install, not to ship.

## `Acme_ModuleCssProbe`

The module-stylesheet contract: any enabled module shipping
`view/frontend/web/css/module.css` is linked into the storefront `<head>` by
`Nebula\StorefrontCore\Model\ModuleAsset\Registry`, with no layout XML, no `excludedFiles`
entry and no theme rebuild.

It answers the one question a dev checkout cannot: does that hold on an install where
nobody can run `npm`. Install it, look at the served page, remove it.

```bash
cp -R dev/fixtures/Acme_ModuleCssProbe <magento-root>/app/code/Acme/ModuleCssProbe
bin/magento module:enable Acme_ModuleCssProbe && bin/magento setup:upgrade

curl -sk https://<store>/ | grep -o 'Acme_ModuleCssProbe/css/module.css'
curl -sk https://<store>/static/frontend/Nebula/Storefront/en_US/Acme_ModuleCssProbe/css/module.css

bin/magento module:disable Acme_ModuleCssProbe
rm -rf <magento-root>/app/code/Acme
```

The rule to look for is `.acme-module-css-probe`. It consumes `var(--color-primary)` and
`var(--spacing)` with literal fallbacks, which is the contract a module stylesheet is asked
to keep: token-driven where the theme provides tokens, still rendering where it does not.

## `Acme_ComponentSourceProbe`

The generated `@source` contract. It ships **component definitions and no frontend
templates**, which is the shape that used to break: discovery accepts a module on either directory,
so the generator emitted a glob for a `view/frontend/templates` this module does not have, and
Tailwind ignored it without a word.

Install it on the layout you want to test, generate, and hold the result to the gate:

```bash
cp -R dev/fixtures/Acme_ComponentSourceProbe <magento-root>/app/code/Acme/ComponentSourceProbe
bin/magento module:enable Acme_ComponentSourceProbe && bin/magento setup:upgrade
bin/magento nebula:storefront-tailwind:sources

# from the theme package, wherever it lives in that layout
node tools/source-paths.mjs --verbose

bin/magento module:disable Acme_ComponentSourceProbe
rm -rf <magento-root>/app/code/Acme
```

Expected: exactly one `@source` for the probe, naming `view/adminhtml/component/*.json`, and every
path resolving. Both halves matter, the missing second glob is the fix, and the resolving first one
is the proof that the generator's relative-path arithmetic is right for that layout.

**Do not commit the `nebula-source.css` a run leaves behind.** That defect is fixed.
## `Acme_AlpineProbe`

The behaviour half of the same contract. A complete third-party module in four files: a
`registration.php`, a `module.xml` that declares no dependency and no sequence, a stylesheet, and a
hand-written ES module that registers an Alpine component inside an `alpine:init` listener. No layout
XML and no PHP beyond registration.

Its markup is **not** shipped with it, and that is the finding rather than a shortcut: a module cannot
put markup on a page here, because the layout strip drops `//block` from every module layout file and the
opt-out lives in a package the third party does not own. So the merchant authors the markup and the
module supplies the behaviour, which is a real pattern, and the only one available today.

```bash
cp -R dev/fixtures/Acme_AlpineProbe <magento-root>/app/code/Acme/AlpineProbe
bin/magento module:enable Acme_AlpineProbe && bin/magento setup:upgrade
php dev/fixtures/seed-alpine-probe.php <magento-root>     # prints /acme-alpine-probe

cd src/magento2-theme-storefront/web
STOREFRONT_BASE_URL=https://<store> npx playwright test module-extension

php dev/fixtures/seed-alpine-probe.php <magento-root> --remove
bin/magento module:disable Acme_AlpineProbe
rm -rf <magento-root>/app/code/Acme
```

The suite **skips** when the page is not seeded, because a fixture that is not installed must not read
as a broken contract. Run it on a Composer install with no `node_modules` if you want the criterion
the issue actually asks for; that is what `mage-agent-check` is.

## `Acme_LayoutProbe`

The markup half of the contract. A module with **no dependency on any Nebula
package**, ordinary layout XML placing one block, and a survival declaration in its own `di.xml`.

The control is the point: remove `etc/di.xml`, regenerate, and the same block is gone from the page
and from the generated strip file. That is what shows the seam is doing the work rather than the
block surviving for some other reason.

```bash
cp -R dev/fixtures/Acme_LayoutProbe <magento-root>/app/code/Acme/LayoutProbe
bin/magento module:enable Acme_LayoutProbe && bin/magento setup:upgrade
curl -sk https://<store>/ | grep 'survived the strip'      # present

bin/magento nebula:layout-strip:build Nebula/Storefront
grep -l acme.layout.probe <magento-root>/var/nebula/layout-strip/Nebula_Storefront/Acme_LayoutProbe/*/default.xml

# the control
mv <magento-root>/app/code/Acme/LayoutProbe/etc/di.xml /tmp/
bin/magento cache:flush
curl -sk https://<store>/ | grep 'survived the strip'      # gone

bin/magento module:disable Acme_LayoutProbe
rm -rf <magento-root>/app/code/Acme
```

Typo a name in `keptBlocks` to see the other half: the storefront stays up and the block is correctly
absent. No command reports the mismatch; compare the generated file with the source.

## `Acme_HeaderActionsProbe`

The header icon slot. A block placed in `nft.header.actions` from a module's own layout
XML lands between the account menu and the wishlist in every header variant, with the survival
declaration in `etc/di.xml` and no copy of `header-actions.phtml`. An empty slot leaves the header
byte-identical.

```bash
cp -R dev/fixtures/Acme_HeaderActionsProbe <magento-root>/app/code/Acme/HeaderActionsProbe
bin/magento module:enable Acme_HeaderActionsProbe && bin/magento setup:upgrade
curl -sk https://<store>/ | grep -B1 -A1 'data-test="acme-header-actions-probe"'   # directly before the wishlist link

bin/magento module:disable Acme_HeaderActionsProbe
rm -rf <magento-root>/app/code/Acme
```

Check it under the centered, stacked and compact header variants.
