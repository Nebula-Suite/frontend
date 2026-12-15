---
title: Architecture
description: "How the Nebula Storefront theme is structured, a module layout strip, JSON-composed pages, and a clean package split, for developers working on a no-legacy Magento 2 storefront."
template: concept
edition: free
related:
  - /storefront/developer/architecture/theming/
  - /storefront/developer/architecture/build-assets/
  - /storefront/developer/getting-started/stack/
  - /storefront/developer/extending/from-a-module/
---

Nebula Storefront is a no-legacy Magento 2 storefront theme. It avoids the usual parent-theme inheritance chain and instead starts every page from a clean slate, then re-adds only what it needs. This page explains how the pieces fit together.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#layout-strip">Layout strip</a></h3>
<p class="card-body">A decorator strips core layout, no parent theme.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#json-page-composition">JSON page composition</a></h3>
<p class="card-body">Pages built from small JSON definitions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#package-split">Package split</a></h3>
<p class="card-body">Each concern in its own package.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#free-and-pro">Free and Pro</a></h3>
<p class="card-body">Pro builds on core and checkout.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#where-checkout-sits">Where checkout sits</a></h3>
<p class="card-body">Checkout still leans on legacy internals.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#theme-type-guard">Theme type guard</a></h3>
<p class="card-body">A guard on the theme row type.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#why-this-shape">Why this shape</a></h3>
<p class="card-body">Why strip-then-re-add holds up.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Layout strip

Nebula Storefront does not inherit from a parent theme. Instead it relies on a **layout strip**: a decorator on Magento's module layout file collector that replaces every module layout file with a stripped copy on a qualifying theme. Containers, handle updates, removals and head metadata stay; blocks, assets and arguments go. With the module markup gone, the theme re-adds only the blocks it wants through its own theme layout XML.

The strip applies only to a frontend theme listed in the `themeCodes` argument of `StorefrontThemeMatcher` (default `Nebula/Storefront`), or a child of one. Other themes and the admin are untouched, and Nebula Storefront needs no parent theme to build on.

Modules adjust the strip per file through `StripRules` in their own `di.xml`: `excludedFiles` passes a file through untouched, `keptBlocks` keeps named blocks, and `strategies` runs a `LayoutDomStrategyInterface` implementation on the stripped document. The strategy pool ships empty.

The strip ships in its own package (`magento2-layout-strip`) with three CLI commands: `nebula:layout-strip:build`, `nebula:layout-strip:status` and `nebula:layout-strip:clear`.

</section>

<section class="panel">

## JSON page composition

On top of the strip, pages are composed from **small JSON page definitions** rather than hand-written layout XML. A composer (`LayoutComposer`) reads definitions from `view/frontend/nft-layout/*.json` and compiles them into **standard Magento layout XML at runtime**.

This is important: there is **no parallel rendering engine** to learn. The JSON is a compact authoring format that produces ordinary Magento layout, so the rest of the framework, blocks, containers, cache, full-page cache, behaves exactly as normal.

Definitions are validated by `LayoutDefinitionValidator`, and a `LayoutGenerate` command supports the workflow.

</section>

<section class="panel">

## Package split

Nebula Storefront is deliberately split so each concern lives in its own package:

- **`magento2-storefront-core`**, the companion module. It owns page composition (the JSON layout compiler) and the **view models** that prepare structured data for templates and Alpine.
- **`magento2-theme-storefront`**, the theme package. It owns templates, assets, Tailwind CSS and TypeScript builds.
- **`magento2-layout-strip`**, the standalone strip package described above.
- **`magento2-csp-utilities`**, strict-CSP tooling: FPC-safe inline-script hashing and an audit command. It depends on no other Nebula package.
- **`magento2-find`**, the layered navigation query layer on OpenSearch: multi-select filters through `post_filter`, a canonical filter URL scheme, and a query modifier pool. Off by default; it changes queries, not templates.
- **`magento2-checkout`**, a standalone, theme-agnostic checkout with **zero Nebula dependencies**. It is part of the stack but not coupled to it, and installs on any theme.

The preferred install entrypoint is the metapackage **`magento2-storefront-stack`**, which pulls the pieces together.

A guiding rule when extending Nebula Storefront: change the correct package rather than patching Magento core.

![The storefront-stack metapackage pulls in the theme, storefront core, layout strip, CSP utilities, checkout, product labels and StoreInfo; the child template, the checkout-storeinfo bridge and the Pro packages install on their own](../images/architecture/package-map.svg)

</section>

<section class="panel">

## Free and Pro

Everything in the package split above is Free. Pro packages from `nebula-pro` build on storefront core or on the checkout and add to the storefront without replacing it.

![Free ships tokens, twelve admin token fields, two skins, variants, module.css, a child theme build, the layout strip, strict CSP tooling and the checkout; Pro adds skin campaigns, token export and import, the shared mega menu panel, CMS content styles, Find, checkout marketing, the Shopify checkout skin and the Promotions Calendar bridge](../images/architecture/free-vs-pro.svg)

</section>

<section class="panel">

## Where checkout sits

Checkout is the main exception to everything above. It is **still special** and continues to lean on **legacy internals**, the layout strip and JSON composition do not (yet) own the checkout flow, and it may rely on legacy behavior until its replacement path is finalized.

Checkout is not the target showcase surface for Nebula Storefront, so treat it as out of the clean-architecture scope for now.

</section>

<section class="panel">

## Theme type guard

Magento stores every theme as a row in the `theme` table with a `type`: 0 physical (files on disk), 1 virtual,
2 staging. Virtual and staging belong to the Visual Design Editor that Magento removed before 2.0, and Nebula Storefront does
not use them: a skin is a token set on the physical `Nebula/Storefront` theme, not a virtual theme.

On every theme registration (`setup:upgrade`, and admin requests in developer mode) core runs
`Registration::checkPhysicalThemes()`, which relabels any physical theme it cannot find on disk as virtual and
never reverses it. For `Nebula/Storefront`, which has no parent, that turns every storefront page into a 500
(`Unable to find a physical ancestor for a theme 'Nebula Storefront'`). Theme rows are cached without a cache tag, so
the 500 only appears after the next `cache:flush`, far from the cause.

storefront-core replaces that check with `Plugin\Theme\RegistrationGuard`:

| Row | Files on disk | Result |
|---|---|---|
| Physical `Nebula/*` | missing | stays physical, warning logged |
| Physical, any other vendor | missing | relabelled virtual, as core does |
| Virtual with a `theme_path` | present | promoted back to physical |
| Virtual without a `theme_path` | n/a | untouched |

Each change also drops the theme's two cache entries (`theme-by-id-<id>` and `theme<full path>`). The guarded prefixes live in
`RegistrationGuard::GUARDED_PREFIXES`. `bin/magento nebula:storefront:theme-audit` still lists rows whose files are
missing, for the case where a theme is genuinely not installed.

A virtual theme without a path, as Magento's own `createVirtualTheme()` makes, does not render on 2.4.9: its
static files are requested under `/static/frontend/_theme<id>/`, which the static handler rejects, and its
custom CSS and JS are injected only by a handful of legacy controllers. Do not build on it.

</section>

<section class="panel">

## Why this shape

The strip-then-re-add model, combined with JSON composition that compiles down to standard layout, lets Nebula Storefront deliver a no-legacy storefront without forking Magento's rendering pipeline. You get a predictable, minimal page tree and a compact authoring format, while every downstream mechanism, caching, blocks, view models, remains ordinary Magento.

</section>
