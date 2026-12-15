# Nebula-Suite/frontend

Formerly `Nebula-Suite/nebula-storefront` (and before that, NFT).

A no-legacy Magento 2 storefront: no RequireJS, no Knockout, no jQuery. Alpine under a strict CSP, a Vite
build, and a tokenized UI layer built on plain CSS custom properties.

Nebula's implementations are independent, and its feature scope was benchmarked against the market.

This is the **monorepo** for every Free storefront package of the Nebula Suite: the theme, its core modules,
the standalone checkout, cookie consent, SEO, reviews, the storefront side of product labels, and the
documentation. Every package lives under `src/` and is published to its own read-only repository (except
`magento2-theme-storefront-child`, which has no mirror yet), so installing one never needs this repository.

## Quick install

This installs the storefront alone. To install every Free Nebula package at once (admin, storefront, sample shop and the rest), run `composer require nebula/suite` instead, see [Nebula Suite](https://github.com/Nebula-Suite/nebula-suite).

From a Magento 2 root with `magento/framework` 103.0.9 or newer (Magento 2.4.9, 103.0.10-alpha1 installs fine) and PHP 8.3, 8.4 or 8.5. Every line
is chained, so the first failure stops the run.

```bash
composer require nebula/magento2-storefront-stack:^1.0 \
  && bin/magento module:enable Nebula_LayoutStrip Nebula_CspUtilities Nebula_StorefrontCore Nebula_Checkout \
  && bin/magento setup:upgrade \
  && bin/magento nebula:layout-strip:status \
  && bin/magento setup:static-content:deploy -f \
  && bin/magento cache:clean
```

A fresh install's admin login asks for two-factor setup by email. Run `bin/magento config:set twofactorauth/general/force_providers google` first, or configure a working email route.

**Theme.** `storefront-core` claims an unclaimed storefront for the Nebula Storefront theme during `setup:upgrade`, so there is
usually nothing to select by hand. `nebula:layout-strip:status` should list `Nebula/Storefront` with
**Qualifies: yes**. If the store already had another theme set explicitly, pick the Nebula Storefront theme under
Content, Design, Configuration and run `bin/magento cache:clean` again.

**Modules.** Name them rather than passing `--all`: on an environment where something is deliberately
disabled, `--all` switches it back on.

**Built assets.** The theme ships its built Vite output in `web/dist`, so an install needs no Node.

### Further reading

The docs are in two sets. For developers, start at [Storefront for developers](docs/developer/index.md):
[Installation](docs/developer/getting-started/installation.md),
[Development checkout](docs/developer/getting-started/development-checkout.md),
[Theming, tokens, variants and skins](docs/developer/architecture/theming.md),
[Child theme, skins and variants](docs/developer/extending/child-theme.md) and
[Troubleshooting](docs/developer/getting-started/troubleshooting.md).
For merchants, see the [merchant docs](docs/user/), starting with
[Configure the storefront](docs/user/storefront/configure.md).

## Runs with the GraphQL endpoint disabled

Shops routinely block `/graphql` at the edge as containment for CVE-2026-75650 (StyleSmuggler). Nebula Storefront
installs, renders and sells on a store where that route returns 403, or where the GraphQL modules are
disabled outright. No package in this stack requires a `*GraphQl` module, ships a schema, or calls the
endpoint. Dynamic data comes from first-class controllers on the `nft` route.

## Packages

The stack metapackage installs the theme, storefront core, layout strip, checkout and the product label
bridge; `storefront-core` pulls in `csp-utilities`. The rest are opt in.

| Directory | Composer package | Magento component | Mirror repository | What it is |
| --- | --- | --- | --- | --- |
| [`src/magento2-theme-storefront`](src/magento2-theme-storefront) | `nebula/magento2-theme-storefront` | theme `frontend/Nebula/Storefront` | [Nebula-Suite/magento2-theme-storefront](https://github.com/Nebula-Suite/magento2-theme-storefront) | The theme: templates, Vite build, tokens, skins |
| [`src/magento2-storefront-core`](src/magento2-storefront-core) | `nebula/magento2-storefront-core` | `Nebula_StorefrontCore` | [Nebula-Suite/magento2-storefront-core](https://github.com/Nebula-Suite/magento2-storefront-core) | View models, admin config, the asset registry, the Tailwind content scan generator |
| [`src/magento2-layout-strip`](src/magento2-layout-strip) | `nebula/magento2-layout-strip` | `Nebula_LayoutStrip` | [Nebula-Suite/magento2-layout-strip](https://github.com/Nebula-Suite/magento2-layout-strip) | Strips module layout XML so the theme composes from nothing |
| [`src/magento2-checkout`](src/magento2-checkout) | `nebula/magento2-checkout` | `Nebula_Checkout` | [Nebula-Suite/magento2-checkout](https://github.com/Nebula-Suite/magento2-checkout) | Standalone checkout with **no Nebula dependencies**, CSS framework agnostic |
| [`src/magento2-csp-utilities`](src/magento2-csp-utilities) | `nebula/magento2-csp-utilities` | `Nebula_CspUtilities` | [Nebula-Suite/magento2-csp-utilities](https://github.com/Nebula-Suite/magento2-csp-utilities) | CSP hashing, the audit command, FPC safe inline handling |
| [`src/magento2-storefront-stack`](src/magento2-storefront-stack) | `nebula/magento2-storefront-stack` | none (metapackage) | [Nebula-Suite/magento2-storefront-stack](https://github.com/Nebula-Suite/magento2-storefront-stack) | Metapackage, the install entry point |
| [`src/magento2-checkout-storeinfo`](src/magento2-checkout-storeinfo) | `nebula/magento2-checkout-storeinfo` | `Nebula_CheckoutStoreInfo` | [Nebula-Suite/magento2-checkout-storeinfo](https://github.com/Nebula-Suite/magento2-checkout-storeinfo) | Marketing blocks for the checkout (USPs, payment marks) |
| [`src/magento2-theme-storefront-child`](src/magento2-theme-storefront-child) | `nebula/magento2-theme-storefront-child` | theme `frontend/Nebula/StorefrontChild` | none yet | Minimal child theme, the template for building your own |
| [`src/module-nebula-cookie-consent`](src/module-nebula-cookie-consent) | `nebula/magento2-cookie-consent` | `Nebula_CookieConsent` | [Nebula-Suite/module-nebula-cookie-consent](https://github.com/Nebula-Suite/module-nebula-cookie-consent) | Consent banner and preferences, Consent Mode v2, script gating, consent log |
| [`src/module-nebula-seo`](src/module-nebula-seo) | `nebula/module-seo` (plus `nebula/module-seo-reviews-bridge` in its `packages/`, no mirror of its own) | `Nebula_Seo`, `Nebula_SitemapRobots` | [Nebula-Suite/module-nebula-seo](https://github.com/Nebula-Suite/module-nebula-seo) | JSON-LD, Open Graph, sitemap hreflang, robots per entity, robots.txt presets |
| [`src/module-nebula-reviews`](src/module-nebula-reviews) | `nebula/module-reviews` | `Nebula_Reviews` | [Nebula-Suite/module-nebula-reviews](https://github.com/Nebula-Suite/module-nebula-reviews) | Product reviews on Magento's own review tables |
| [`src/module-nebula-product-label-storefront`](src/module-nebula-product-label-storefront) | `nebula/module-product-label-storefront` | `Nebula_ProductLabelStorefront` | [Nebula-Suite/module-nebula-product-label-storefront](https://github.com/Nebula-Suite/module-nebula-product-label-storefront) | Draws the product labels of `nebula/module-product-label` (Nebula admin) on the storefront product card |

Each directory under `src/` is named after its mirror repository. Cookie consent, SEO and reviews were
standalone repositories until the consolidation and the product label bridge was published from
nebula-admin; each was imported with its full history, and its old repository is now its mirror.

Cross-repository requirements: `nebula/module-seo` requires the free Nebula admin framework
(`nebula/admin`) and the product label bridge requires `nebula/module-product-label`, both from
[Nebula-Suite/admin](https://github.com/Nebula-Suite/admin).

The Pro storefront packages (`magento2-storefront-pro`, `magento2-find`, `magento2-checkout-marketing`,
`magento2-checkout-skin-shopify` and `magento2-storefront-promotions-calendar`) are part of Nebula Pro and live
in its own repository.

Two related packages stay in their own repositories because they are useful outside Nebula Storefront:
[`magento2-icons-payment`](https://github.com/Siteation/magento2-icons-payment) and
[`magento2-hyva-icons-payment`](https://github.com/Siteation/magento2-hyva-icons-payment).

## Repository layout

```
src/        the packages (above), one directory per mirror repository
docs/       user and developer docs, assembled into the docs site by Nebula-Suite/nebula-docs
dev/        CI scripts, seed scripts for test data, the PHPUnit bootstrap and stubs
dev-tools/  the split map (splits.json) and the nebula-dev-tools pin CI runs the gates from
```

## Development

The root `composer.json` is a development harness (`nebula/frontend`, type `project`), never published.
It resolves every package under `src/` through a path repository, so the PHP gates run against the
packages in this checkout.

```
npm --prefix src/magento2-theme-storefront/web ci   # the theme's web/ build
npm run build        # Vite build for the theme
npm run typecheck    # tsc --noEmit
composer install     # root dev harness, resolves every package locally for PHPStan and PHPUnit
composer analyse     # PHPStan across the storefront PHP packages
composer test        # PHPUnit over src/*/Test/Unit
composer validate-all
```

Cookie consent, SEO and reviews keep the rootless unit harness they had as standalone repositories, in
their own `dev-tools/unit`:

```
composer install --working-dir=src/module-nebula-seo/dev-tools/unit --no-plugins --no-scripts
(cd src/module-nebula-seo && dev-tools/unit/vendor/bin/phpunit)
```

CI (`.github/workflows/ci.yml`) runs all of it on every pull request; `e2e.yml` runs the Playwright smoke
suite against a store on demand. See [Testing and CI](docs/developer/operations/testing-ci.md).

### Working from a clone

To develop against your own clone, point Composer at it with path repositories. The theme is developed against a real Magento install this way, with this repository checked out under `package-source/`.

```bash
mkdir -p package-source \
  && git clone git@github.com:Nebula-Suite/frontend.git package-source/frontend \
  && composer config repositories.nebula-frontend path 'package-source/*/src/*' \
  && composer require nebula/magento2-storefront-stack:^1.0
```

Then run the same module enable, `setup:upgrade`, static deploy and cache clean steps as the quick install.

The glob has to reach `src/*` **inside** the clone. A generic `package-source/*` matches the monorepo root (`nebula/frontend`, type `project`) and never sees the packages, so the install looks like it worked while `module:status` lists no `Nebula_Storefront*` module at all.

No `options.versions` block is needed. Each package aliases `dev-main` to its release line (`1.3.x-dev` for the storefront packages), and Composer resolves a feature branch that descends from `main` to `dev-main` as well, so the intra-stack `^1.0` constraints are satisfied from any ordinary working branch. Pin versions explicitly only on a branch with no `main` in its ancestry.

After changing theme sources, rebuild the Vite output:

```bash
npm ci --prefix package-source/frontend/src/magento2-theme-storefront/web \
  && npm run build --prefix package-source/frontend/src/magento2-theme-storefront/web
```

## Publishing (splits)

The `Split` workflow (`.github/workflows/split.yml`, calling the shared engine in
Nebula-Suite/nebula-dev-tools) runs `git subtree split` for each entry of
[`dev-tools/splits.json`](dev-tools/splits.json) on every push to `main`, and fast-forwards the mirror's
`main` to the result; a tag on this repository (`1.2.0` or `v1.2.0`) is pushed to every mirror as well.
Nothing is force pushed: a mirror whose `main` is not an ancestor of the split fails, which is why every
mirror's history was imported here rather than copied.

- **The publication list is `dev-tools/splits.json`**, not the contents of `src/`. A package added under
  `src/` is not published until it is listed there, in the same change.
- Each package's `README.md` must link `github.com/Nebula-Suite/frontend/tree/main/src/<dir>`; the engine
  refuses to publish a mirror that does not say where to edit.
- A package must not carry its own `.github/workflows`; its checks belong in the root CI.
- Never push to a mirror by hand: the next run would refuse to move its `main`. Pull requests are opened
  here, never on a mirror.

Publishing needs the `SUITE_APP_ID` and `SUITE_APP_KEY` repository secrets (the Nebula-Suite App). Without
them the split job fails. No package is on Packagist yet.

## Third-party software

The storefront packages ship the open-source projects below. Each keeps its own licence and copyright; thank you to their maintainers. Versions come from the theme lockfile (`src/magento2-theme-storefront/web/package-lock.json`), except where the table says the version was read from the built file. The checkout bundle has no lockfile; it is built from the same `@alpinejs/csp` 3.17.6. Copyright lines and licence texts for the shipped code are in [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md). Each package that ships third-party code also carries its own `THIRD-PARTY-NOTICES.md`, because Composer installs one package at a time.

| Project | Version | Licence | Used for | Ships in |
| --- | --- | --- | --- | --- |
| [Alpine.js](https://alpinejs.dev) (`@alpinejs/csp`, typed against `alpinejs`) | 3.17.6 | MIT | Storefront and checkout interactivity | `web/dist/nft-core.*.js` (theme), `magento2-checkout/.../js/checkout.js` |
| [Vue](https://github.com/vuejs/core) `@vue/reactivity` and `@vue/shared`, bundled by Alpine | 3.5.41 (in the built files) | MIT | Reactivity core inside Alpine | `web/dist/nft-core.*.js` (theme), `magento2-checkout/.../js/checkout.js` |
| [Tailwind CSS](https://tailwindcss.com) | 4.3.5 | MIT | Utility CSS, compiled at build | `web/dist/nft-core.*.css` |
| [Fylgja](https://fylgja.dev) (`@fylgja/tailwindcss` 1.0.4, `tokens` 2.3.0, `base` 2.2.0, `utilities` 2.2.0, `badge` 2.1.0, `breadcrumbs` 2.1.0, `card` 2.0.2, `input-group` 2.0.0, `toast` 1.0.0, `form-extend` 1.1.0) | per package, listed in the first column | MIT | Base styles, tokens and components, compiled into the CSS | `web/dist/nft-core.*.css` |
| [`@fylgja/alpinejs-dialog`](https://github.com/fylgja/alpinejs-dialog) | 2.3.0 | MIT | Dialog behaviour | `web/dist/nft-core.*.js` |
| [Heroicons](https://heroicons.com) (outline set) | v2 outline, version not recorded | MIT | Icon path data | `ViewModel/Icons.php` in `magento2-storefront-core` |

### Composer packages

These are installed by Composer with their own licence files. Nothing from them is copied into this repository.

| Package | Constraint | Licence | Required by |
| --- | --- | --- | --- |
| [guzzlehttp/guzzle](https://github.com/guzzle/guzzle) | ^7.4 | MIT | `magento2-storefront-core` |
| [fylgja/fonts-provider](https://github.com/fylgja/php-fonts-provider) | ^1.0 | MIT | `magento2-storefront-core` |
| [fylgja/props-builder](https://github.com/fylgja/php-props-builder) | ^2.3 | MIT | `magento2-storefront-core` |
| [siteation/magento2-storeinfo](https://github.com/Siteation/magento2-storeinfo) | ^4.0 | MIT | `magento2-storefront-stack` |
| [siteation/magento2-storeinfo-menus](https://github.com/Siteation/magento2-storeinfo-menus) | ^2.0 | MIT | `magento2-storefront-stack` |
| [siteation/magento2-storeinfo-usps](https://github.com/Siteation/magento2-storeinfo-usps) | ^2.1 | MIT | `magento2-storefront-stack`, `magento2-checkout-storeinfo` |
| [siteation/magento2-storeinfo-payments](https://github.com/Siteation/magento2-storeinfo-payments) | ^2.2 | MIT | `magento2-checkout-storeinfo` |
| [siteation/magento2-icons-payment](https://github.com/Siteation/magento2-icons-payment) | >=1.0.0 | MIT | `magento2-checkout-storeinfo` |

Merchant-chosen fonts are downloaded at runtime from Fontsource or Google Fonts and keep their own licences (mostly OFL-1.1). None are committed here.

The back/forward cache header rule follows [magento/magento2#40750](https://github.com/magento/magento2/pull/40750) and GrimLink's [magento-patch-bfcache](https://github.com/GrimLink/magento-patch-bfcache), rebuilt as Nebula code. See [Back/forward cache](docs/developer/operations/bfcache.md).

Not shipped: dev tooling (Vite, Vitest, esbuild, Playwright, axe-core).

Cookie consent, SEO, reviews and the product label bridge ship no third-party code; cookie consent's
`module.js` is built from its own TypeScript with esbuild.

## Licence

Every package in this repository is open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses.

The `LICENSE` (or `LICENSE.md`) file in each package is authoritative for that package. The monorepo root carries the same dual OSL 3.0 and AFL 3.0 licence.
