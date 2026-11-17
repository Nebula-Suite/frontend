# Nebula_Checkout — frontend assets

The module **owns its frontend build** (unlike today, where the checkout is one entry in the theme's
esbuild pipeline). Goal: `composer require` + `setup:upgrade` yields a working, styled checkout with **no
theme Node build required**.

## Layout

```
web/
  js/
    checkout.js        ← compiled, self-contained bundle (committed prebuilt; see build below)
    (src/)             ← TS sources ported from the theme (component + config + recaptcha utils)
  css/
    tokens.css         ← design-token contract (present) — load first
    checkout.css       ← default skin, POC-built with Tailwind @apply (TODO)
    checkout.fylgja.css← alternate skin on Fylgja, drop-in (TODO)
```

## JS bundle (step 3 of the extraction)

Port from the theme, changing three things:
1. **Own the Alpine bootstrap.** Today `ts/checkout.ts` registers `nftCheckout` against a `window.Alpine`
   that the theme's `ts/core.ts` creates + `start()`s. Here the module must `import Alpine from
   '@alpinejs/csp'`, register `nftCheckout`, and `Alpine.start()` itself (guarded so it no-ops if a host
   already started Alpine). This is what makes it drop-in.
2. **Bring the shared utils in-bundle.** Copy `util/config.ts` (JSON-island reader) and `recaptcha.ts`
   (`getToken`) from the theme into `js/src/` so the bundle has no theme imports.
3. **Keep the endpoints** `/nft/checkout/{estimateShipping,shippingInformation,paymentInformation,coupon}`
   until/unless the route is renamed (see module README → "Route strategy").

Build with a tiny in-module esbuild step (IIFE or ESM, `target: es2022`, minified) → `web/js/checkout.js`.
**Commit the built file** so a plain `composer require` works (Bonlineco pattern). A `package.json` +
`esbuild.mjs` will live here.

## CSS: the framework-agnostic skin system (shipped)

The template carries only semantic `.c-*` classes — **no utilities in markup**. `css/src/tokens.css` defines
every visual value as a `--checkout-*` custom property, bridged to the storefront token contract
(`--color-*` / `--radius-*` / `--size-*`) with literal fallbacks for standalone use. A **skin** styles the
semantic classes using those tokens; swapping the skin needs zero markup change.

```
css/
  src/
    tokens.css          ← the token contract (authored)
    checkout.css        ← default skin — hand-authored modern CSS (authored)
    checkout.fylgja.css ← Fylgja skin scaffold, co-maintained (authored, WIP)
  tokens.css            ← built (cssnano-minified, committed) — loaded by layout
  checkout.css          ← built (cssnano-minified, committed) — loaded by layout
  package.json · postcss.config.js · .browserslistrc
```

### Build — minimal (bundle + cssnano, NO transpile)

`npm --prefix css install && npm --prefix css run build`. cssnano minifies only; it does **not** lower
nesting/custom-media or add colour fallbacks (that transform work is what we avoid — **not** Lightning CSS).
A modern `.browserslistrc` keeps nothing needlessly lowered. Modern features authored and shipped intact:
custom properties, `color-mix()`, `:focus-visible`. Built files are **committed** so `composer require` works
with no build. (Per okf/decisions/minimal-css-build.)

### Layers

Tokens sit in `@layer theme` and the skin rules in `@layer components`, matching the NFT theme's layer
names. Each sheet declares the order (`properties, theme, base, nft-prose, components, utilities`) so it also
works when loaded on its own. A host theme's unlayered rules beat the skin; layered ones follow the order.

### Skin model: base + thin overrides

`tokens.css` (contract) and `checkout.css` (**base structural skin**) are always loaded. A **skin** is a thin
override file layered on top (`tokens → checkout.css → <skin>.css`): it re-declares a few `--checkout-*`
tokens and tweaks a handful of rules. Because it loads after the base and uses the same single-class `.c-*`
selectors, its rules win by source order — so skins are tiny and cheap.

- **Default** = tokens + base `checkout.css` (hand-authored modern CSS; a valid production skin — Tailwind is
  POC-only).
- **Fylgja** `checkout.fylgja.css` — alternate skin: pill buttons, softer shapes, `--checkout-hue`/`--chroma`
  oklch re-theming.
- **Add-on skins** = a separate module that registers a skin (e.g. `nebula/magento2-checkout-skin-shopify`,
  the commercial Shopify-style reference).

**Selection is a backend setting**: Stores → Config → Siteation → Checkout (Native) → General → **Checkout
Skin**. Skins are registered in `Model\SkinPool` (di.xml — `default` + `fylgja` built-in; add-ons merge their
own entry). `Block\Checkout` loads the selected skin's CSS via `pageConfig` (PHP → **reset-immune**, no layout
`<css>`) + its `bodyClass`; `Observer\FocusedCheckoutShell` strips the site header/footer on checkout for
**every** skin (the checkout owns its own minimal chrome). Installing a skin add-on makes it appear in the
dropdown automatically — no CLI, no template/layout override.

### Extension points (for add-ons)

The template renders three layout containers via `getChildHtml()` so add-ons inject UI with **no template
override**: `checkout.express` (top — express-pay), `checkout.payment.extra` (payment step; gate with
`x-show="paymentMethod === '…'"`), `checkout.summary.extra` (order summary). Empty by default. See
`docs/5b-payment-surfaces.md`.

`checkout.summary.item.extra` is the per line one: each of its child blocks renders once per summary line,
under the product name, after `setData('item', $item)`. A block there brings its own CSS, because the
checkout does not load the theme's tokens or utilities.

### Accessibility (hard requirement)

Radio groups are `<fieldset>`+`<legend>`; the step is `aria-current="step"`; the summary is a named
complementary landmark; every input is labelled; error text is `role="alert"`, status text `aria-live`;
`:focus-visible` renders a visible ring (`--checkout-focus-ring`). Verify with Playwright.

### Extending the success-page order-status timeline

The success page (`nebula_checkout/success/active`) shows a generic order-status timeline
(`Block\Success\Timeline`). It derives each step's state from the Magento order state/status and shows
native shipment tracks. Carrier/tracking extensions (PostNL, Sendcloud, …) hook in two ways — no
template override:

1. **Map statuses / add steps** — merge into `Model\Timeline\StepPool` via `di.xml`:

   ```xml
   <type name="Nebula\Checkout\Model\Timeline\StepPool">
     <arguments>
       <argument name="steps" xsi:type="array">
         <item name="delivered" xsi:type="array">
           <item name="statuses" xsi:type="array">
             <item name="postnl_delivered" xsi:type="string">postnl_delivered</item>
           </item>
         </item>
       </argument>
     </arguments>
   </type>
   ```

2. **Inject tracking UI** — add a block to the per-step layout container
   `checkout.success.timeline.<code>` (e.g. `checkout.success.timeline.shipped`) in
   `checkout_onepage_success.xml`. It renders inside that step, alongside the native tracks.
