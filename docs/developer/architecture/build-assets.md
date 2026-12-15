---
title: Build & assets
description: "How the Nebula Storefront theme builds and serves its CSS and JavaScript, Vite content hashing, dev HMR, Tailwind v4, the content-scan generator, and CSP-safe TypeScript/Alpine."
template: concept
edition: free
related:
  - /storefront/developer/architecture/overview/
  - /storefront/developer/getting-started/workflow/
  - /storefront/developer/operations/testing-ci/
---

The Nebula Storefront theme builds its own CSS and JavaScript in the theme package rather than relying on legacy Magento asset pipelines (no RequireJS, no LESS). This page explains how those assets are built and served, and why the pipeline is shaped the way it is.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#vite-build-and-the-manifest-contract">Vite build and the manifest contract</a></h3>
<p class="card-body">Hashed files and a manifest.json.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-built-bundle-is-committed">The built bundle is committed</a></h3>
<p class="card-body">Why dist is tracked and ignored.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#dev-hmr-mode">Dev HMR mode</a></h3>
<p class="card-body">Toggle hot reload for development.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#tailwind-css-v4-with-fylgja">Tailwind CSS v4 with Fylgja</a></h3>
<p class="card-body">One stylesheet from Tailwind and Fylgja.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-content-scan-generator">The content-scan generator</a></h3>
<p class="card-body">Generate the scan list, no hand safelist.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#typescript-and-csp-safe-alpine">TypeScript and CSP-safe Alpine</a></h3>
<p class="card-body">Typechecked, CSP-safe Alpine bundles.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Vite build and the manifest contract

`vite build` emits **content-hashed** files plus a `manifest.json`. A PHP view model reads that manifest and resolves a **logical entry name**, `nft-core`, `nft-catalog`, `nft-customer`, `nft-checkout`, `nft-orders`, to its hashed URL. A phtml partial emits the resolved tags, replacing hardcoded `dist/*.js` references.

Why it matters:

- Content-hashed filenames change whenever the contents change, so a browser never serves a stale bundle. This **kills the stale `static/version<N>` class of bug**.
- Pages load **per-page ES-module bundles**, so each surface only ships the JavaScript it needs.
- The manifest formalizes the older ad-hoc JSON-island approach into a proper PHP ↔ JS contract.

</section>

<section class="panel">

## The built bundle is committed

`web/dist/` is **tracked in git**, and it is also listed in `.gitignore`. That looks like a contradiction. Both halves are load-bearing, so do not "tidy" either one away.

**Tracked**, because the published package has to carry compiled assets. `split.yml` publishes tracked content only, a consumer install has no Node toolchain, and the asset registry reads `dist/.vite/manifest.json` at runtime. An untracked `dist/` publishes a theme with no CSS and no JavaScript: the install succeeds and the storefront renders unstyled.

**Ignored**, because Tailwind's automatic content detection walks the Vite root and skips whatever `.gitignore` ignores. Un-ignore `dist/` and Tailwind scans its own previous bundle, compiling the class names it finds there back into the next one. Measured at **+1,722 bytes** on `nft-core.css` in a single rebuild, and it compounds. `@source not` does not fix this; it made the bundle 2 kB larger still.

Tailwind honours the ignore **pattern** rather than git's tracking status, so the two coexist cleanly.

After a rebuild the freshly hashed files are ignored, so they never appear in `git status`, and a normal `git add` would commit the deletions of the old bundle without the new one.

A pull request does not commit `dist/` or the template-class safelist at all, and CI fails one that does. When every PR committed them, each merge made every other open PR conflict. After a merge, CI on `main` regenerates both and commits them in one commit, using:

```bash
npm run build:commit   # vite build, then git add --force dist
```

So a checkout of a branch carries the `dist/` of the `main` it started from. Build locally before judging a branch in a browser, and leave the output uncommitted. `npm run build` itself stays git-free, because consumers rebuild assets from inside `vendor/` where there is no repository.

</section>

<section class="panel">

## Dev HMR mode

A developer hot-reload mode is toggled with:

```
bin/magento nft:frontend:hmr --enable
```

When enabled, the view model emits the **Vite dev-server** client and module URLs instead of the built assets, so template, CSS and component edits reload live. A **developer-mode-only** CSP relaxation covers the HMR socket. Production CSP is unchanged, the relaxation never applies outside developer mode.

</section>

<section class="panel">

## Tailwind CSS v4 with Fylgja

The theme has one stylesheet, `web/css/app.css`, built on [`@fylgja/tailwindcss`](https://www.npmjs.com/package/@fylgja/tailwindcss): Tailwind CSS v4 utilities plus Fylgja's tokens, base and components in one cascade. The `@source` lines live in `web/css/sources.css`. Tailwind only emits a utility rule when it finds that class string in a scanned source.

A key constraint drives the rest of this page: the served build (`@tailwindcss/vite`) scans **only files inside the Vite root (`web/`)** plus the module graph. Every `@source "../…"` glob whose target sits outside `web/` is silently ignored. This means utilities used **only** inside `.phtml` or `.json` templates (never in `web/**`, an `@apply` cluster, or a scanned safelist) were purged from the shipping bundle, the cause of a series of "utility never compiled" render bugs (collapsed swatch dots, an unpinned mini-cart flyout, an invisible PDP main image, a single-column PDP layout, and more).

Every skin uses this one build. A skin changes token values, not the stylesheet.

</section>

<section class="panel">

## The content-scan generator

The proper fix replaces a hand-maintained safelist with a generator:

```
bin/magento nebula:storefront-tailwind:sources
```

It scans **every template**, `.phtml` and `.json`, variants included, under the theme's module template directories (and any configured companion module), harvests the utility classes they use, and writes them to `web/css/generated/tailwind-scanned.txt`. Because that file lives **inside** `web/`, `@tailwindcss/vite` honours it and compiles the listed utilities.

It extracts classes from the three ways markup carries them:

1. static `class="…"` attributes;
2. PHP class-string variables echoed into markup (e.g. `$dotShape = $pdp ? 'h-9 w-9 rounded-full' : '…'`);
3. Alpine `:class` expressions, including single-quoted state literals nested inside a double-quoted binding.

Gates keep prose, URLs, aria labels and CSS values out, so only class-list-shaped tokens survive. The generated scan is a **superset of every live hand-safelist token**, swapping to it added 0 real classes and dropped only stale ones. This retires the hand-maintained `web/css/tailwind-safelist.txt` and the inert `@source "../…"` globs.

In a dev checkout, prefer:

```
bin/magento nebula:storefront-tailwind:sources --scanned-only
```

The `--scanned-only` flag regenerates just the scan file and skips module discovery, so the Nebula source partials and asset manifest don't drift to whatever modules happen to be locally registered. Run the full command only in a full-module environment where you intend to rebuild the Nebula partials.

**Rule:** regenerate the scan, then rebuild, after editing the class list a template carries. Never rely on an `@source` glob that escapes `web/`, those are inert under the served build.

## Classes Nebula Pro templates use

A shop installs this bundle prebuilt and without Node, so the generator above never sees Nebula Pro's templates and a utility only a Pro template uses would compile nowhere. `web/css/pro-classes.txt` lists those classes and `sources.css` reads it as an `@source`, so they land in nft-core itself. A separate Pro stylesheet cannot do this: module stylesheets load before nft-core, so `hidden md:flex` would lose to the core `flex` at md.

The file is generated from a nebula-pro checkout with the same `TemplateClassScanner`, never edited by hand. It also carries the option values of the editor's select fields (`py-0` for row padding None, `max-w-md` for a Small video), because a saved row prints those into a template that never names them:

```
php dev/check-pro-classes.php <Nebula-Suite/frontend checkout> --write
```

Pro CI runs the same script without `--write` against Nebula-Suite/frontend main and fails when a Pro template uses a class the list lacks. So a Pro change that needs a new utility lands here first.
</section>

<section class="panel">

## TypeScript and CSP-safe Alpine

- TypeScript bundles are built from the theme and are **gated by a `tsc --noEmit` typecheck**, a type error fails the build rather than shipping.
- Interactivity uses the **CSP-safe Alpine build** (`@alpinejs/csp`). Components are written as single-statement, eval-free expressions, so the storefront runs under a strict `script-src 'self'` with no `unsafe-eval`.

</section>
