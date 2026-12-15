---
title: Bring your own CSS
description: "What you can restyle on the storefront without a build, what needs a child theme build, and what is a direction rather than a feature."
template: concept
edition: free
related:
  - /storefront/developer/extending/child-theme/
  - /storefront/developer/architecture/theming/
  - /storefront/developer/extending/from-a-module/
---

The storefront reads its look from design tokens: plain CSS custom properties on `:root`. Skins change token values. The stylesheet that consumes them ships already built, so a shop on the shipped theme needs no Node and never installs Tailwind itself.

This page sorts what you can change today by how much work it takes, and says plainly where the story stops.

## What you can swap

Pick the card for what you want to change. The first four routes are shipped and each has a walkthrough below.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#walkthrough-1-change-tokens-in-the-admin">Brand colours, radii, shadows</a></h3>
<p class="card-body">Design Tokens fields in the admin.</p>
<p class="card-meta"><span class="tag tag-free">No build</span><span>Shipped</span><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#walkthrough-2-ship-a-skin">A full visual reskin</a></h3>
<p class="card-body">Skin JSON manifest in a child theme or a module.</p>
<p class="card-meta"><span class="tag tag-free">No build</span><span>Shipped</span><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#walkthrough-3-add-css-from-a-module">Styles for your own module</a></h3>
<p class="card-body">A plain <code>module.css</code> in your module.</p>
<p class="card-meta"><span class="tag tag-free">No build</span><span>Shipped</span><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#walkthrough-4-build-your-own-stylesheet-in-a-child-theme">The whole stylesheet, plus your own CSS and scripts</a></h3>
<p class="card-body">Child theme with its own <code>web/</code> build.</p>
<p class="card-meta"><span class="tag">Node 24 build</span><span>Shipped, tested in CI</span><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#another-css-framework">The CSS framework</a></h3>
<p class="card-body">Your own layer on the same tokens.</p>
<p class="card-meta"><span class="tag">Build</span><span>Direction, not shipped or tested</span><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<details>
<summary>Compare the routes in one table</summary>

| You want to change | Route | Build needed | Status |
| --- | --- | --- | --- |
| Brand colours, radii, shadows | Design Tokens fields in the admin | No | Shipped |
| A full visual reskin | Skin JSON manifest in a child theme or a module | No | Shipped |
| Styles for your own module | `view/frontend/web/css/module.css` | No | Shipped |
| The whole stylesheet, plus your own CSS and scripts | Child theme with its own `web/` build | Yes, Node 24 in your build | Shipped, tested in CI |
| The CSS framework | Your own layer on the same tokens | Yes | Direction, not shipped or tested |

</details>

## At a glance

<div class="cards cards-wide">
<div class="panel">

### Need Node?

Only for Walkthrough 4 and a framework of your own. Routes 1 to 3 need no build, and a shop on the shipped theme never installs Tailwind.

</div>
<div class="panel">

### Need a deploy?

Admin tokens and skins need a cache flush. A module's `module.css` needs `setup:static-content:deploy` in production mode.

</div>
<div class="panel">

### Who does it?

Walkthrough 1 is for a merchant. Walkthroughs 2 to 4 are for a developer with a child theme or a module.

</div>
<div class="panel">

### After an upgrade?

Routes 1 to 3 keep working after `composer update`. A child build keeps serving the old CSS until you rebuild. See [Upgrades](#upgrades).

</div>
</div>

The checkout page (`nebula/magento2-checkout`) has its own `--checkout-*` tokens, which fall back to the storefront tokens, and its own checkout skin setting. That part is work in progress and not covered here.

## Concepts

Four ideas carry every route on this page.

<div class="cards cards-wide">
<div class="panel">

### Tokens

`web/css/tokens.css` in `nebula/magento2-theme-storefront` defines the contract as plain custom properties, with no framework directives. Its header lists every family: brand, neutrals, shape, layout, type, status, banner, titles, footer, arrows and cards. Colours are `light-dark()` pairs, so light and dark mode come from one definition. Shape tokens sit on the `@fylgja/tokens` scale.

</div>
<div class="panel">

### Skins

A skin is a JSON manifest. It sets token values, variants and layout flags, and never changes the stylesheet. The theme ships two, `default` and `midnight`. More come from any theme in the fallback chain (`Magento_Theme/templates/skins/<key>.json`) and from modules that name a manifest in their `di.xml`.

</div>
<div class="panel">

### One stylesheet

Every skin uses `web/css/app.css`, built on `@fylgja/tailwindcss`: Tailwind CSS v4 utilities plus the Fylgja base and components in one cascade. The layer order is declared once at the top:

```css
@layer properties, theme, base, nft-prose, components, utilities;
```

`web/css/theme.css` maps the tokens into Tailwind with `@theme inline`, so a utility such as `bg-primary` reads `var(--color-primary)`.

</div>
<div class="panel">

### Runtime overrides

The active skin's tokens and the admin's design token fields are written per request as one `:root{…}` rule in a `<style>` element, after the stylesheet (`Block\ThemeHead::rootVarsCss()`). It wins over the defaults without a rebuild. Its hash is added to `style-src`, so it works under the enforced CSP. Details are in [Theming](/storefront/developer/architecture/theming/#runtime-overrides-no-rebuild).

</div>
</div>

<section class="panel">

## Walkthrough 1: change tokens in the admin

<p class="panel-meta"><span class="tag tag-free">No build</span><span class="tag">No deploy</span></p>

No code and no deploy. This is the route for a merchant or for a quick brand check. Fill in the fields at **Stores > Configuration > Nebula > Nebula Storefront > Design Tokens**, save, and the next page view shows the new values. An admin value outranks the active skin.

<p><button type="button" class="btn" commandfor="byo-admin-tokens" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps for changing tokens in the admin">Show the steps</button></p>

<dialog id="byo-admin-tokens" class="doc-dialog" aria-labelledby="byo-admin-tokens-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="byo-admin-tokens-title">Change tokens in the admin: steps</h2>
<button type="button" class="btn" commandfor="byo-admin-tokens" command="close">Close</button>
</div>
<div class="doc-dialog-body">

1. Open **Stores > Configuration > Nebula > Nebula Storefront > Design Tokens**.
2. Pick the scope (default, website or store view) and fill in the fields you want. Every field is optional, and an empty field keeps the skin's value.
3. Save. A render affecting change clears the full page and block cache itself, so the next page view shows the new values.

An admin value outranks the active skin. Fonts have their own fields in the Appearance group. A token with no admin field is set by a skin.

<details>
<summary>Which tokens have an admin field</summary>

The fields are the list in `Nebula\StorefrontCore\Model\Token\TokenList`. Free has twelve: `--color-primary`, `--color-secondary`, `--color-tertiary`, `--color-bg`, `--color-surface`, `--color-fg`, `--color-muted`, `--color-border`, `--radius-control`, `--radius-surface`, `--shadow-card` and `--shadow-pop`. A value the storefront would drop is refused on save. A module adds its own editable tokens through the `tokens` argument of `TokenList` in its `di.xml`, so a token is a config entry, not code.

</details>

</div>
</dialog>

:::note[Pro]
`nebula/magento2-storefront-pro` adds token export and import (Design Tokens format, for a Figma round trip) and skin campaigns. See [Skin campaigns](/storefront/developer/architecture/theming/#skin-campaigns-pro).
:::

</section>

<section class="panel">

## Walkthrough 2: ship a skin

<p class="panel-meta"><span class="tag tag-free">No build</span><span class="tag">Child theme or module</span></p>

A skin sets any token, plus default variants and layout flags. It can live in a child theme or in a module, and needs no build either way.

<p><button type="button" class="btn" commandfor="byo-ship-skin" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps for shipping a skin">Show the steps</button></p>

<dialog id="byo-ship-skin" class="doc-dialog" aria-labelledby="byo-ship-skin-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="byo-ship-skin-title">Ship a skin: steps</h2>
<button type="button" class="btn" commandfor="byo-ship-skin" command="close">Close</button>
</div>
<div class="doc-dialog-body">

**In a child theme:**

1. Create `Magento_Theme/templates/skins/acme.json` with a `key` that matches the filename and `"default": false`.
2. Put your values in `tokens`, for example `--color-primary`, `--color-on-primary`, `--radius-control` and `--font-heading`.
3. Flush the cache, then select the skin at **Stores > Configuration > Nebula > Nebula Storefront > Skin**.

```sh
bin/magento cache:flush
```

**In a module**, for a skin that works on any theme in the chain: put the manifest at `view/frontend/skins/acme.json` and name it in the module's `etc/di.xml`.

**Register the skin:**

```xml
<type name="Nebula\StorefrontCore\Model\Skin\Registry">
    <arguments>
        <argument name="skins" xsi:type="array">
            <item name="acme" xsi:type="string">Acme_StorefrontSkin::skins/acme.json</item>
        </argument>
    </arguments>
</type>
```

`Module_Name::path` resolves to `<module>/view/frontend/path`. Add `Nebula_StorefrontCore` to the module's `<sequence>` and run `setup:upgrade` once to enable it. A theme skin with the same key wins over the module's, and when the module is removed a store that used it falls back to no skin.

Either way there is no build and no static content deploy for the manifest itself. To check the result, view the page source: the `:root` rule after the stylesheet links carries your values. The fields are in the [Manifest reference](/storefront/developer/architecture/manifest-reference/) and the steps in [Child theme, skins and variants](/storefront/developer/extending/child-theme/#add-your-own-skin).

</div>
</dialog>

</section>

<section class="panel">

## Walkthrough 3: add CSS from a module

<p class="panel-meta"><span class="tag tag-free">No build</span><span class="tag">Static deploy in production</span></p>

Ship one plain stylesheet at `<your module>/view/frontend/web/css/module.css`. Every enabled module that ships it gets a `<link>` on every skin after `setup:upgrade`, loaded before the theme bundle. In production mode, run `setup:static-content:deploy` as well, or the file returns 404 and the browser refuses it.

<p><button type="button" class="btn" commandfor="byo-module-css" command="show-modal" aria-haspopup="dialog" aria-label="Show the details of adding CSS from a module">Show the details</button></p>

<dialog id="byo-module-css" class="doc-dialog" aria-labelledby="byo-module-css-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="byo-module-css-title">Add CSS from a module: steps</h2>
<button type="button" class="btn" commandfor="byo-module-css" command="close">Close</button>
</div>
<div class="doc-dialog-body">

Read the tokens with literal fallbacks:

```css
.acme-widget {
    color: var(--color-primary, #2563eb);
    border-radius: var(--radius-control, 0.25rem);
}
```

Two rules apply:

* Scope selectors to your own markup, because a module stylesheet is unlayered and an unlayered rule beats any layered rule of the theme, whatever the load order.
* Do not write Tailwind utility classes in module templates: the prebuilt theme CSS scans the theme only, so they compile nowhere.

Full contract on [Extending the theme from a module](/storefront/developer/extending/from-a-module/).

A skin's own font files work the same way: `bin/magento nebula:storefront:skin-fonts:download <skin>` writes the `@font-face` rules into the skin module's `module.css`. See [Theming](/storefront/developer/architecture/theming/).

</div>
</dialog>

</section>

<section class="panel">

## Walkthrough 4: build your own stylesheet in a child theme

<p class="panel-meta"><span class="tag">Node 24 build</span><span class="tag">Tested in CI</span></p>

Use this when you want Tailwind utilities in your own templates, or CSS and scripts that ship as part of the theme bundle. It needs Node 24 or newer on the machine that builds, never on the server.

`nebula/magento2-theme-storefront-child` is the starting point. It builds the parent's whole stylesheet and all five parent bundles (`nft-core`, `nft-catalog`, `nft-customer`, `nft-cart` and `nft-orders`) from its own `web/`, with your CSS on top.

:::caution[Keep all five bundles]
Magento reads the Vite manifest whole from the first theme in the fallback chain that has one. So once your child has a `web/dist`, the parent's bundles are no longer served. Keep all five entries in your build, or the minicart, product page or account scripts are gone.
:::

<p><button type="button" class="btn" commandfor="byo-child-build" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps for building your own stylesheet">Show the steps</button></p>

<dialog id="byo-child-build" class="doc-dialog" aria-labelledby="byo-child-build-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="byo-child-build-title">Build your own stylesheet: steps</h2>
<button type="button" class="btn" commandfor="byo-child-build" command="close">Close</button>
</div>
<div class="doc-dialog-body">

1. Copy the package to `app/design/frontend/<Vendor>/<theme>`, or install your copy as a Composer package in `vendor/`.
2. Rename the theme in `registration.php`, `theme.xml` and `composer.json`, and delete the fixture variant `Magento_Theme/templates/variants/header/child-fixture.json`.
3. Build:

   ```bash
   cd web/
   npm install
   npm run build
   ```

4. Commit `web/dist/`. A Composer install has no Node, so the built files ship with the theme.
5. Activate the theme and flush the cache.

**How the build fits together:**

* `web/vite.config.ts` finds the parent by walking up from `web/` to `vendor/nebula/magento2-theme-storefront`. Set `NEBULA_STOREFRONT_DIR` when the parent is elsewhere. Alpine, Fylgja and Tailwind resolve from the child's own `node_modules`.
* `web/css/source/app.css` imports the parent's `app.css` as `@nebula/storefront/css/app.css`, so the parent templates, tokens and `theme.css` come along. It adds `@source` lines for your own templates. Your rules go at the end and load after the whole parent stylesheet.
* `web/ts/*.ts` re-export the five parent entries under the same manifest keys. Add your own code to one of them, or add a sixth entry in `vite.config.ts`.

The parent's CI copies this template into a fresh 2.4.9 shop in both layouts (`app/design` and `vendor/`), builds it with its own `npm install`, and fails unless all five bundles are built and served by the child (`dev/ci-child-build.sh`, job `child-build`).

</div>
</dialog>

</section>

<section class="panel">

## Another CSS framework

<p class="panel-meta"><span class="tag">Not shipped</span><span class="tag">Not tested</span></p>

What is true today: the tokens are plain custom properties that any stylesheet can read. The templates, however, carry Tailwind and Fylgja class names (the generated list `web/css/generated/tailwind-scanned.txt` holds 959 distinct tokens harvested from the 169 theme templates, utilities and component classes together, with a few plain words among them). Using another framework means mapping those classes or overriding the templates in a child theme. Treat it as a direction until someone has built and tested one.

</section>

## Limits

<div class="cards cards-wide">
<div class="panel">

### Child themes without a build

* A child theme without its own build cannot add Tailwind utilities. Its templates are not scanned when the parent's CSS is built, so a utility used only there is missing from the served CSS. Use classes the parent already ships, `module.css`, or Walkthrough 4.
* There is no theme level plain stylesheet. `module.css` is found per module only, so a child theme that wants one plain file without a build ships a small module, or overrides a module's `module.css` through view fallback.

</div>
<div class="panel">

### Modules

* No Tailwind utilities in module templates on the prebuilt theme. See [Known limitations](/storefront/developer/getting-started/limitations/).
* A `<css>` asset in a module's layout `<head>` never loads: the layout strip keeps only title, meta, attributes and removals in `<head>`. Use `module.css`, see [Why not layout XML](/storefront/developer/extending/from-a-module/#why-not-layout-xml).

</div>
<div class="panel">

### Own child builds

* An own child build replaces the parent's JavaScript as well as its CSS. It cannot add to the parent's bundle; it rebuilds all of it.
* The Tailwind version is pinned exactly across three packages (`tailwindcss`, `@tailwindcss/vite` and `@tailwindcss/cli`), in the parent and in the child template alike. `tools/cms-jit-parity.mjs` and `tools/child-parity.mjs` fail the parent's CI when they drift.

</div>
<div class="panel">

### The built CSS

* The theme's built CSS under `web/dist/` is committed and regenerated by the build, never edited by hand. See [Build & assets](/storefront/developer/architecture/build-assets/).
* There is no skin without Tailwind: Fylgja is built on top of Tailwind v4 in the same cascade.

</div>
</div>

## Upgrades

![On the shipped theme an upgrade is composer update, setup:upgrade, a static deploy in production and a cache flush; a child theme with its own build also compares the parent's pins and entries, rebuilds and commits web/dist, and serves the old parent assets until then](../images/extending/upgrade-path.svg)

<div class="cards cards-wide">
<div class="panel">

### Admin tokens, skins and `module.css`

`composer update`, no Node. The new theme CSS arrives prebuilt and your values keep applying on top.

</div>
<div class="panel">

### Child theme with its own build

Your `web/dist` keeps serving the old parent CSS and JavaScript until you rebuild. After a parent update, compare the parent's `web/package.json` pins and `web/vite.config.ts` entries with your copy of the child template, update yours, rebuild, commit `web/dist/`, and check the parent changelog for token or template changes. The parent's parity check covers the shipped child template, not your copy.

</div>
</div>
