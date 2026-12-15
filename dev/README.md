# Nebula Storefront dev test-data & environment

Getting the local store (Laravel Valet, `https://shop.test`, EU-only, base+display EUR)
into a state where every storefront surface is testable. The store ships without the fixtures/config
some surfaces need, so they self-suppress until seeded, that repeatedly cost time. Run these once
(idempotent) after a DB rebuild.

## Seed scripts (idempotent)

```
php package-source/frontend/dev/seed-nl-test-data.php
php package-source/frontend/dev/seed-weee-test-data.php
php package-source/frontend/dev/seed-gallery-test-data.php
bin/magento cache:flush
```

- **`seed-nl-test-data.php`**: NL customers with a valid (allowed-country) default address so
  address-book prefill works:
  - `nl-tester@example.com` / `NftCheckout1!`
  - `roni_cost@example.com` / `roni_cost3@example.com` (Veronica Costello, her Luma default is US,
    which the EU-only store rejects, so she gets an NL default here). Also gets a **2nd NL shipping
    address** (Rotterdam) so the ship-to-multiple-addresses flow (Multishipping) has ≥2 destinations.
    Veronica is the natural multishipping test account.
- **`seed-weee-test-data.php`**: enables Weee, creates a `fixed_product_tax` attribute + FPT values
  on `24-MB01` / `24-WB04`, and sets `tax/defaults/country=NL` (required, an empty tax country falls
  back to US, which has no FPT, so catalog pages show nothing).
- **`seed-gallery-test-data.php`**: creates `nft-gallery-many`, a simple product with eight images
  (Luma tops out at five), so the PDP thumbnail rail has more images than fit beside the main image.
  The theme's `tests/e2e/gallery.spec.ts` runs against it. It saves in the `crontab` area: in
  `adminhtml` the Nebula Roles guard refuses every field because a CLI run has no admin user.
  The theme's e2e global setup runs this seed itself against the install it finds, so a default
  e2e run writes `nft-gallery-many` and `nft-gallery-showcase` to that shop (visible in search,
  sitemap and indexers). Only point the suite at a dev install. Set `STOREFRONT_SKIP_SEED=1` to skip the
  seed; it is also skipped for a remote `STOREFRONT_BASE_URL` or when `STOREFRONT_GALLERY_PATH` or
  `STOREFRONT_GALLERY_SHOWCASE_PATH` is set. A failing seed aborts the run with an error naming the script
  and install path.

## Required dev config (runtime, not in git)

| Setting | Value | Why |
|---|---|---|
| `carriers/flatrate/active` | `1` (price 5) | Checkout needs ≥1 working shipping method; `tablerate` was the only active one and has no NL data |
| `carriers/freeshipping/active` | `1` | Second method to test rate selection |
| `cataloginventory/options/stock_threshold_qty` | `10` | Enables the "Only N left" low-stock line (simple + configurable) |
| `tax/defaults/country` | `NL` | So Weee FPT resolves (set by the Weee seed) |

reCAPTCHA is OFF by default (checkout/forms self-suppress). To test it ON, configure
`recaptcha_frontend/type_recaptcha_v3/*` + `type_for/place_order`.

## Test products & data gotchas

- **FPT (Weee):** test on **`joust-duffle-bag`** (SKU `24-MB01`, seeded with FPT) → €36.00 incl €2.00
  FPT. **NOT** `affirm-water-bottle` (SKU **`24-UG06`**, no FPT), this exact mismatch wasted an hour.
  A product's URL key ≠ its SKU; verify the SKU before asserting on price/stock.
- **Low stock ("Only N left"):** seed a product/variant with qty ≤ 10 (e.g. `24-MB01`, or the
  `MH01-XS-Black` variant of the Chaz Hoodie). MSI **salable** qty = source qty − reservations, so
  the displayed number can be lower than what you set (placed test orders reserve stock).
- **Test coupon:** `H20` = 70% off the **Affirm water bottle only** (rule condition), it won't
  discount other products.

## Verifying in-browser (authoritative)

Playwright with the cached headless Chromium (see the `nft-browser-verification` memory):
`~/Library/Caches/ms-playwright/chromium_headless_shell-1208/...`, `playwright-core` in the npx cache,
`ignoreHTTPSErrors: true`. Read the Alpine component state with
`window.Alpine.$data(document.querySelector('[x-data=nftCheckout]'))`. Attach a
`securitypolicyviolation` listener to catch CSP regressions; run the no-legacy canary
(`require.js|requirejs|jquery|knockout|data-bind|.less`, excluding the home CMS copy false-positive).

## After a template change

Rebuild CSS (`npm --prefix package-source/nebula/magento2-theme-storefront/web run build:css`).
Tailwind only compiles classes it finds, so new utility classes are missing until the rebuild. Then
`bin/magento cache:flush`. Rebuild JS too when TS changed.

## Regenerating the Tailwind safelist without a shop

```
php dev/regen-safelist.php
```

Runs storefront-core's own generator (the `nebula:storefront:build --scanned-only` code) against this checkout and
rewrites `web/css/generated/tailwind-scanned.txt`. No Magento, no store lock. Layout XML from
`nft-layout/*.json` still needs the real command.

Do not commit the safelist or `web/dist/` on a branch; CI fails a pull request that does. The
`generated-on-main` job in `ci.yml` regenerates and commits both after each merge. A checkout serving
a branch therefore carries main's `dist/`, so run this script and `npm run build` before measuring the
branch in a browser.

## Checking the CMS component vocabulary without a shop

```
php dev/check-vocabulary.php <path-to-nebula-pro-checkout> [<extra-module-checkout>...]
```

Runs storefront-pro's `nebula:storefront:cms:vocabulary` audit against this checkout and a Nebula-Suite/nebula-pro checkout,
which carries the command and the component templates.
Every module found in a `registration.php` of any of them counts as enabled. Pass the
Nebula-Suite/module-nebula-seo checkout as an extra one to see its FAQ templates, as a shop does. It reads the skin bundles in
the theme's `web/dist`, so build first. CI runs it in the `node-build` job after the Vite build.

## CI render smoke

`ci-render-smoke.sh` and `ci-seed-render-smoke.php` back the `Free render smoke` job in `.github/workflows/ci.yml`.
They install a throwaway shop with the storefront stack, seed one category and one product, and request the home page,
the category and the product under every gallery layout. Run it locally against a fresh code tree:

```
composer create-project --repository-url=https://mirror.mage-os.org/ magento/project-community-edition=2.4.9 /tmp/render-magento --no-dev --ignore-platform-reqs
dev/ci-render-smoke.sh /tmp/render-magento ci_render_local 8791
```

The seed gives the product a label, which the smoke asserts on the category page card. The stack requires `nebula/module-product-label-storefront`, so the jobs check out nebula-admin next to this checkout (`../admin`) and register it with `dev/ci-admin-repo.sh`.

It needs MariaDB (root/root unless `DB_USER` and `DB_PASSWORD` are set) and OpenSearch on `localhost:9200`.
Its database and index prefix are dropped on exit. Never point it at a dev shop's code tree.
