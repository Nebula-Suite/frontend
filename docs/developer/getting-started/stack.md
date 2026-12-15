---
title: The stack
description: "Which package owns what across the Nebula Storefront stack, the runtime dependency chain, and the optional add-ons."
template: concept
edition: free
related:
  - /storefront/developer/getting-started/installation/
  - /storefront/developer/architecture/overview/
  - /packages/
---

Nine packages ship. Four are the runtime storefront, one is the install entrypoint, three are the
checkout family, one of which is deliberately usable on its own, and one is the layered navigation query
layer.

All nine are developed in a single repository and published to one Composer package each, so a change that
spans packages is one commit and one release.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-storefront">The storefront</a></h3>
<p class="card-body">Packages that make the shop.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#layered-navigation">Layered navigation</a></h3>
<p class="card-body">Filters and navigation.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-checkout-family">The checkout family</a></h3>
<p class="card-body">Checkout packages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dependency-chain">Dependency chain</a></h3>
<p class="card-body">What requires what.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#ownership-rules">Ownership rules</a></h3>
<p class="card-body">Which package owns what.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## The storefront

### `nebula/magento2-storefront-stack`

The metapackage and install entrypoint. It contains no code, it exists to pull in the runtime stack with
one `composer require`.

Requires: `magento2-layout-strip`, `magento2-storefront-core`, `magento2-theme-storefront`,
`magento2-checkout`.

### `nebula/magento2-theme-storefront`

The theme itself: storefront templates, layout overrides, the Vite-built CSS and TypeScript bundles, Alpine
components, design tokens and skin definitions. Its `web/` directory is a self-contained Node project.

Path after install: `vendor/nebula/magento2-theme-storefront`

### `nebula/magento2-storefront-core`

The companion module: view models, helper blocks, config sources, JSON layout composition, controllers, the
Vite manifest resolver, the token/skin/variant registries, the content-scan generator, and the wiring that
connects the theme to Magento. Nearly every admin setting the theme responds to is defined here.

Path after install: `vendor/nebula/magento2-storefront-core`

### `nebula/magento2-csp-utilities`

Content Security Policy helpers: inline-script hash registration, so allowances survive full-page cache, and
a CSP audit command. It depends on no other Nebula package and is usable on any Magento 2 project.

Path after install: `vendor/nebula/magento2-csp-utilities`

### `nebula/magento2-layout-strip`

The frontend layout strip. On a qualifying theme it strips Magento module layout output before the theme
re-adds intentional output, which is what lets the theme have no parent. Other themes and the admin are
untouched.

Path after install: `vendor/nebula/magento2-layout-strip`

## Layered navigation

### `nebula/magento2-find` *(Pro only, off by default)*

The query layer for layered navigation on OpenSearch. When enabled per store it applies several options per
filter (`?color=49,52`), moves the selected filters to `post_filter` so each facet is counted without its own
selection, records slider bounds per range attribute, and runs a query modifier pool that other modules
extend. It changes queries, not templates. It is Pro only: it requires `nebula/magento2-storefront-pro`, so
requiring it pulls Pro in. A Free shop must not require it. It is not in the metapackage.

Path after install: `vendor/nebula/magento2-find`

## The checkout family

### `nebula/magento2-checkout`

A standalone, theme-agnostic native Alpine checkout, a single-page Delivery → Payment flow over Magento's
service contracts.

**It has zero `nebula/*` dependencies.** It installs on any theme (this one, stock Magento, Luma-family, a
third-party Hyvä theme) and a CI job enforces that by installing it alone, with no sibling packages present.
It has its own skin model, marketing zones, admin configuration and extension points, independent of the
storefront theme's.

Path after install: `vendor/nebula/magento2-checkout`

### `nebula/magento2-checkout-storeinfo` *(optional)*

A bridge that renders Siteation StoreInfo USP rows and payment marks into the checkout's marketing zones.
Framework-agnostic, no Hyvä runtime. When installed it supersedes the checkout's own built-in USP strip.

Requires the StoreInfo and payment-icon packages, which live outside this repository.

### `nebula/magento2-checkout-skin-shopify` *(optional, commercial)*

A Shopify-style skin add-on for the checkout: pure CSS plus one `di.xml` registration, no PHP logic and no
template override. Installing it adds an option to the *Checkout Skin* dropdown. It also registers two
marketing style presets, selectable independently of the skin.

## Dependency chain

```
magento2-storefront-stack  (metapackage)
├── magento2-layout-strip
├── magento2-storefront-core
│   ├── magento2-csp-utilities
│   └── magento2-layout-strip
├── magento2-theme-storefront
│   └── magento2-storefront-core
├── magento2-checkout          (no Nebula dependencies)
├── module-product-label-storefront
└── siteation/magento2-storeinfo, -storeinfo-menus, -storeinfo-usps

magento2-find                  (optional, Pro only; requires magento2-storefront-pro)
```

Optional add-ons sit outside the metapackage and are installed explicitly:
`magento2-find`, `magento2-checkout-storeinfo` and `magento2-checkout-skin-shopify`.

All intra-stack requirements are pinned to `^1.0`, and every package carries the same version, see
[Installation](/storefront/developer/getting-started/installation/) for what that means when you require them.

## Ownership rules

1. Theme markup, styling and storefront JavaScript belong in the **theme package**.
2. Magento integration logic, view models, config, registries, controllers, belongs in
   **`magento2-storefront-core`**.
3. Module layout stripping belongs in **`magento2-layout-strip`**.
4. Anything CSP-related that is not theme-specific belongs in **`magento2-csp-utilities`**.
5. Layered navigation queries, the filter URL scheme and query modifiers belong in **`magento2-find`**.
6. **Never** add a `nebula/*` dependency or a theme token to **`magento2-checkout`**. Its independence is
   the point, and a CI job will fail the change.
