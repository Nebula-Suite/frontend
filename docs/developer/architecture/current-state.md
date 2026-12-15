---
title: Current state
description: "What the Nebula Storefront stack already covers on the storefront, its key technical patterns, and its known limits."
template: reference
edition: free
related:
  - /storefront/developer/architecture/overview/
  - /storefront/developer/getting-started/limitations/
  - /changelog/
---

What the Nebula Storefront stack does today, area by area, from the core architecture to the limits that still apply.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#core-architecture">Core architecture</a></h3>
<p class="card-body">A no-legacy theme on normal pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#working-storefront-features">Working storefront features</a></h3>
<p class="card-body">What the stack already covers.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#build-and-assets">Build and assets</a></h3>
<p class="card-body">Vite, hashed files, the build chain.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#token-and-skin-engine">Token and skin engine</a></h3>
<p class="card-body">Three layers between look and markup.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#authored-content">Authored content</a></h3>
<p class="card-body">One stylesheet for classless WYSIWYG output.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#modern-css-components">Modern CSS components</a></h3>
<p class="card-body">Key surfaces on well supported modern CSS.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#reusable-ui-components">Reusable UI components</a></h3>
<p class="card-body">The small shipped component library.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#quality-and-ci">Quality and CI</a></h3>
<p class="card-body">Smoke suite and the gates around it.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#content-security-policy">Content Security Policy</a></h3>
<p class="card-body">Enforce mode with script-src self.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#known-limits">Known limits</a></h3>
<p class="card-body">What still applies, with its own page.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Core architecture

Nebula Storefront is a no-legacy storefront theme. Across normal storefront pages it avoids
parent-theme inheritance, RequireJS, KnockoutJS, jQuery and LESS.

Instead of inheriting a parent theme, Nebula Storefront starts from a **layout strip**: a
decorator on the module layout file collector strips module layout output on
qualifying themes, and the theme re-adds only the blocks it wants through its
own layout. Modules keep files or blocks through per-file rules in their own
`di.xml`.

Pages are composed from **small JSON page definitions** that are compiled into
standard Magento layout at runtime, there is no parallel rendering engine to
learn. `magento2-storefront-core` owns that composition, plus the view models that
prepare structured data for templates and Alpine.

The main exception is **checkout**. Checkout is still special and may rely on
legacy behavior until its replacement path is finalized.

</section>

<section class="panel">

## Working storefront features

At a high level, the stack already covers:

1. Theme shell, header, menu, footer and messages.
2. Catalog listing and product detail rendering.
3. Category configuration, banners and product cards.
4. Cart, mini cart and account surfaces.
5. Search, swatches, gallery data and configurable product behavior.
6. Admin-switchable **variants** for header, menu, footer and card designs.
7. Admin-switchable **skins**, a full visual reskin selected from configuration.
8. Styled authored (CMS/WYSIWYG) content, product and category descriptions.
9. A set of reusable, token-driven **UI components** (price, rating, avatar, pager,
   menu, accordion, quantity stepper, tabs, tooltip).
10. **Light and dark mode** on every skin, plus an admin brand colour.

</section>

<section class="panel">

## Build and assets

1. **Vite** builds the theme assets and emits content-hashed files plus a
   `manifest.json`; a view model resolves logical entry names (for example
   `nft-core`, `nft-catalog`, `nft-customer`) to their hashed URLs. Content
   hashing removes the stale `static/version<N>` class of bug.
2. A dev **HMR** mode (`nft:frontend:hmr --enable`) serves assets from the Vite
   dev server, with a developer-mode-only CSP relaxation for the HMR socket
   (production is unchanged).
3. **Tailwind CSS v4** with Fylgja, in one stylesheet (`web/css/app.css`, built on
   `@fylgja/tailwindcss`). Utilities compile only from sources inside the theme's
   `web/` directory.
4. A **content-scan generator** (`bin/magento nebula:storefront-tailwind:sources`)
   scans every template, `.phtml` and `.json`, variants included, for the
   utility classes they use and writes them where Tailwind can see them. This
   replaces a hand-maintained safelist and fixes a class of "utility never
   compiled" render bugs.
5. **TypeScript** bundles are built from the theme, gated by a `tsc --noEmit`
   typecheck.
6. Interactivity uses the **CSP-safe Alpine build** (`@alpinejs/csp`);
   components are written as single-statement, eval-free expressions.

</section>

<section class="panel">

## Token and skin engine

The theme separates *what a page looks like* from *its markup*, in three layers:

1. **Tokens.** A single, engine-neutral token file defines colors, sizes, radii,
   fonts and shadows as CSS custom properties on `:root`, plus semantic aliases
   (control/surface radii, card/pop shadows, focus ring). Colors use `oklch`
   with hue/chroma knobs.
2. **Variants.** Header, menu, footer and card components each discover their
   available designs from co-located JSON manifests. An admin selection (or a
   skin's default) picks which one renders.
3. **Skins.** A skin registry discovers skin manifests and exposes them to admin
   configuration (`nebula_storefront/skin/active`, store-scoped). A skin declares its
   **token overrides**, its default variants and layout flags. Token
   overrides land in the one `:root{…}` rule in `<head>`, so a skin can
   retune any token without new markup. Switching a render-affecting setting
   automatically invalidates full-page and block cache.

The theme ships the default skin and a demo skin, midnight; a child theme or a module
can add more. Every skin uses the
theme's one stylesheet, so a skin changes token values and component defaults and
never the CSS that is served. Switching a skin needs no rebuild.

**Light and dark mode** work on every skin: the neutral tokens are `light-dark()`
pairs that flip with the document's `color-scheme`, driven by a `dark` class on
`<html>`, set before first paint by a no-flash setter and switchable from the
header. An admin brand colour re-themes either mode without new markup.

**Fylgja adoption** has completed its planned migration phases: templates use
Fylgja's real classes and variable-driven utilities (buttons, cards, badges,
breadcrumbs, input groups, toasts, and layout utilities such as
`grid-cols`, `container`, `gap` and `align`), alongside Tailwind utilities, and the
theme ships a set of reusable token-driven UI components on top (see *Reusable UI
components* below). Fylgja runs on Tailwind v4 in the same cascade, so the
stylesheet is one build, not two.

**Other CSS frameworks** are a direction, not a current feature. The tokens are
plain CSS custom properties that no framework owns, but the templates carry
Tailwind and Fylgja class names today, and no other framework is shipped or tested.

</section>

<section class="panel">

## Authored content

A single engine-neutral stylesheet styles classless Magento WYSIWYG output:
headings, paragraphs, lists, links, tables, blockquotes, images and code, all
from the design tokens, scoped to a content wrapper. It is loaded by every skin,
so authored content looks identical across skins from one source of edits. CMS
pages, product short/full descriptions and category descriptions are wrapped in
it. (This is standard WYSIWYG content, not PageBuilder, which is intentionally
out of scope, and requires no Nebula dependency.)

</section>

<section class="panel">

## Modern CSS components

Recent work rebuilds key surfaces on modern, well-supported CSS (container
queries, `subgrid`, intrinsic grids, logical properties, and fluid units),
authored in the shared content stylesheet so every skin updates from one edit:

1. A **two-column product page** (media next to buy box) driven by a container
   query rather than viewport breakpoints.
2. A rebuilt **gallery** with an intrinsic thumbnail rail and a native
   `<dialog>` **lightbox** for full-size zoom (CSP-safe, native focus/Escape).
3. A semantic **specification list** using `subgrid` for aligned columns.
4. **Product-card grids** on one token-driven primitive (`nft-grid`) that reflows
   to the available space instead of hard-coded column counts, capped by a
   column token (`--grid-max-cols`; product strips cap at 4).

</section>

<section class="panel">

## Reusable UI components

On top of the migrated vocabulary the theme ships a small library of
**framework-agnostic UI components** for the repeatable pieces a storefront needs
but a utility framework doesn't provide. Each is a single semantic class, driven by
design tokens with `--`-prefixed modifiers and variables, authored native-HTML-first
(native elements and CSS before JavaScript), and rendered the same on every skin
from one set of rules:

1. **Presentational**, a price display (sale / was / price range states), a read-only
   star rating with fractional fill, and an avatar (initials or image).
2. **Navigation**, a pager, a consolidated menu / mega-menu, and an accordion built
   on native `<details>`.
3. **Interactive**, a quantity stepper (a native number input with −/+ controls),
   tabs (a keyboard-navigable radio group with zero JavaScript), and a tooltip (a
   native hover / focus bubble).

They are token-bound, so a skin or brand override re-themes them, and are candidates
to publish as a standalone "Fylgja UI" set.

</section>

<section class="panel">

## Quality and CI

1. A committed **Playwright** smoke suite drives the live storefront and asserts
   the critical pages boot the Alpine runtime with a strict, eval-free
   `script-src` and zero uncaught errors. This is the effective CSP-regression
   gate.
2. **PHPStan** runs at level 6, Magento-aware, per package, with a zero baseline
   on the core modules.
3. Each Nebula package is its own repo with its own **GitHub Actions** CI
   (build, typecheck, static analysis); the storefront e2e job runs on demand
   against a reachable store.

</section>

<section class="panel">

## Content Security Policy

The storefront runs CSP in **enforce** mode: `script-src 'self'` with no
`unsafe-inline` or `unsafe-eval`, and a split `style-src` (hashed) /
`style-src-attr 'unsafe-inline'`. Inline scripts are allowed via **sha256 content
hashes** registered through Magento's collector path, so the allowances survive
full-page cache and Varnish. A CSP audit command helps keep new code compliant.

</section>

<section class="panel">

## Known limits

The full list, including what is unverified, has its own page:
**[Known limitations](/storefront/developer/getting-started/limitations/)**.

In short: CMS-content JIT utility compilation is designed but not built; the Mollie redirect resolver is
unverified; compatibility is claimed only for Magento 2.4.9; and the checkout is standalone but is not the
showcase surface.

</section>
