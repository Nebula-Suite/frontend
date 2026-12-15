---
title: Theming, tokens, variants & skins
description: "How the Nebula Storefront theme separates what a page looks like from its markup, across an engine-neutral token contract, JSON-manifest variants, and admin-selectable skins."
template: concept
edition: free
related:
  - /storefront/developer/architecture/skins/
  - /storefront/developer/architecture/skin-tokens/
  - /storefront/developer/extending/bring-your-own-css/
---

The Nebula Storefront theme separates *what a page looks like* from *its markup*. A page's structure is authored once; its appearance is decided by three layers that stack on top of each other, a token contract, component variants, and skins. None of these layers requires a rebuild to re-theme a running store.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-three-layers">The three layers</a></h3>
<p class="card-body">Tokens, variants and skins.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#tokens-the-engine-neutral-contract">Tokens</a></h3>
<p class="card-body">The engine-neutral contract.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#variants-co-located-component-designs">Variants</a></h3>
<p class="card-body">Co-located component designs.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#skin-campaigns-pro">Skin campaigns (Pro)</a></h3>
<p class="card-body">Timed skin and token changes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#one-stylesheet">One stylesheet</a></h3>
<p class="card-body">Every skin shares one.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## The three layers

- **Tokens** define the raw design values (colours, sizes, radii, fonts, shadows) as CSS custom properties.
- **Variants** choose which template renders for a component (header, menu, footer, card).
- **Skins** bundle token overrides, default variants and layout flags into a single admin-selectable appearance.

</section>

<section class="panel">

## Tokens: the engine-neutral contract

Tokens are defined **once**, in a single engine-neutral file that emits plain CSS custom properties on `:root`. All CSS, theme, module, and authored content, consumes `var(--token)`; nothing hard-codes a colour or size. Because the file is plain `:root{}` with no framework directives, the contract stays independent of any CSS framework.

- **Colours** use `oklch` with `--hue` / `--chroma` knobs, so a brand can be re-tuned at runtime.
- **Other families** cover `--size-*` (spacing/size scale), `--radius-*`, `--font-*`, and `--shadow-*`.
- **Semantic aliases** sit on top of the primitives, control/surface radii, card/pop shadows, and a focus ring, so higher layers reference intent, not raw scale steps.
- Neutral tokens are `light-dark()` pairs that flip with the document's `color-scheme`, giving light and dark mode from one definition.

### Runtime overrides, no rebuild

Skin token overrides and the admin's design tokens are written per request as one `:root{…}` rule in a `<style>` element (`Block\ThemeHead::rootVarsCss()`), rendered through `$secureRenderer` so its sha256 is added to `style-src`. It comes after the compiled stylesheet, so it wins over the defaults without a rebuild, and it covers any token.

![The skin manifest and the admin Design Tokens fields merge into one :root rule that loads after the prebuilt stylesheet, so it overrides the tokens.css defaults; a Pro skin campaign swaps the skin and token values for a date window](../images/architecture/token-skin-flow.svg)

The editable tokens are listed in `Nebula\StorefrontCore\Model\Token\TokenList`. Each entry names the custom property, a label, a type (`color`, `length`, `shadow`), the config path, and optionally aliases, a derived on-colour and `light-dark()` defaults. Tokens kept under `nebula_storefront/tokens/` get an admin field automatically (`Plugin\Config\TokenFields` adds the Design Tokens group), so a new token is one entry and no system.xml. Another module adds tokens through the `tokens` argument of `TokenList` in its `di.xml`; an entry with the same name replaces the built-in one.

```xml
<type name="Nebula\StorefrontCore\Model\Token\TokenList">
    <arguments>
        <argument name="tokens" xsi:type="array">
            <item name="color-ink" xsi:type="array">
                <item name="label" xsi:type="string">Ink</item>
                <item name="type" xsi:type="string">color</item>
                <item name="configPath" xsi:type="string">nebula_storefront/tokens/color_ink</item>
                <item name="aliases" xsi:type="array">
                    <item name="old" xsi:type="string">color-text</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

Values are checked per type (`Model\Token\ValueValidator`): an invalid value is skipped so the theme default stays. An alias is written as `--color-text: var(--color-ink)`, so CSS that uses an old name keeps working after a rename. The rule itself is built by Fylgja's Props Builder (`fylgja/props-builder`) in `Model\Token\RootCss`, which also escapes `<`.

</section>

<section class="panel">

## Variants: co-located component designs

Each of four component types, **header, menu, footer, card**, discovers its available designs from co-located JSON manifests. A registry reads the manifests (each carries a key, label, template, default, and ordering metadata) and caches the result until cache flush.

- Which variant renders is resolved by a single precedence: an explicit admin selection, then the active skin's default for that type, then the registry default.
- A variant is just a template plus metadata, so adding one is a matter of dropping in a new manifest, no code change to the picker.
- A footer manifest can list the separate footer bands it renders itself (`"owns": ["menus", "info", "payments", "usps"]`), and those bands then stay out while it is active. Without the key, `columns` and `mega` own the menus and `mega` owns the USP strip.

</section>

<section class="panel">

## Where to go next

- [Skins](/storefront/developer/architecture/skins/): what a skin declares, skin fonts, cache safety on switch and the shipped skins.
- [Skin tokens](/storefront/developer/architecture/skin-tokens/): the banner and component option tokens a skin can set.
- [Manifest reference](/storefront/developer/architecture/manifest-reference/): skin and variant manifest fields and the configuration paths.

</section>

<section class="panel">

## Skin campaigns (Pro)

`nebula/magento2-storefront-pro` adds skin campaigns: a named change of skin and design tokens on chosen store views between an optional start and end. Merchants manage them under **Content > Design > Skin Campaigns** (ACL `Nebula_StorefrontPro::skin_campaigns`), on Nebula's admin grid and form.

- **Storage.** `nebula_nft_skin_campaign` and `nebula_nft_skin_campaign_store` (store id 0 for all store views). Dates are UTC, the end is exclusive, and the form converts from store time. Save through `Nebula\StorefrontPro\Model\Campaign\Repository`: the resource model validates every save and refuses an enabled campaign that overlaps another enabled one on a shared store view.
- **Rendering.** `Model\Campaign\Resolver::running($storeId)` picks the campaign for the request. Frontend plugins on `ThemeConfig::activeSkin()` and `TokenValues::raw()` apply it, so campaign values pass the same checks as the Design Tokens fields and land in the same hashed `:root` rule. There is no free CSS or JS.
- **Cache.** The `nebula_storefront_skin_campaign_boundary` cron runs every minute and cleans `full_page` and `block_html` once whenever the set of running campaigns changes. Without cron, cached pages keep the old look until they expire; the campaign grid warns after 10 silent minutes.
- **Preview.** `Model\Campaign\PreviewToken` signs 30 minute links (`?storefront_skin_preview=`) with the crypt key, bound to one campaign and one store view. A request with the parameter is never cached.
- **Token import.** `Model\Token\Import::parse()` reads DTCG, Tokens Studio or Style Dictionary JSON in memory and matches names exactly against `TokenList`. The campaign form and the Appearance config group use it to prefill fields; the file is never stored.
- **Token export.** `Model\Token\Export::forStore()` writes the custom properties a store view renders (`ThemeConfig::rootVariables()`) as a Design Tokens 2025.10 resolver file, through Props Builder with `parseAs: 'dtcg'`. The Appearance group's **Export Tokens** button and `bin/magento nebula:storefront:tokens:export` use it. See [Figma round trip](#figma-round-trip-pro).

A token another module adds to `TokenList` appears on the campaign form and in the import without further work. The admin screens need the Nebula admin (`Nebula_Grid`, `Nebula_Form`); without it the menu entry is hidden and the storefront side still works.

### Figma round trip (Pro)

A designer can take a store's tokens into Figma and bring the edits back without retyping values.

1. **Export.** In **Stores > Configuration > Nebula Storefront > Appearance**, pick a store view scope and click **Export Tokens**, or run:

   ```sh
   bin/magento nebula:storefront:tokens:export --store=default --output=nebula-default.resolver.json
   ```

   Without `--output` the file goes to stdout and the notes to stderr. Without `--store` the default store view is used. On website or default scope the button exports that scope's default store view.
2. **Edit.** Load the file in a Figma plugin or token tool that reads DTCG. The file is a resolver document with one set; a tool that only reads a plain DTCG token tree can take the object inside `resolutionOrder[0].sources[0]`. Keep the token names: Import matches by exact name.
3. **Import.** Export DTCG JSON from the tool (a resolver document or a plain tree with `$value` keys) and choose it under **Import a Token File** on the same scope. Matching fields fill; nothing is saved until **Save Config**.

What the file holds:

- Every custom property the storefront writes into its `:root` rule for that store view: the active skin's tokens and fonts, the Appearance fonts, the brand colours and Design Tokens fields, the derived on-colours and the aliases (as `{references}`). Only the names in `TokenList` fill a field on import; the rest come back as "no token with this name" and are there for the designer.
- Font stacks (`--font-<role>`) as `fontFamily` tokens. Props Builder only types a stack whose name contains `family`, so `Export` adds these itself.
- A `light-dark()` colour as its light colour. The format has no dark mode. Importing it fills the single colour field, and the dark half keeps the skin's value, the same as typing the colour by hand.

What it leaves out, listed under the button and on stderr: values the format cannot express, such as `calc()`, `clamp()`, `color-mix()` or another `var()` inside a colour, and a `none` shadow. A token that references a left out token is left out too.

The export reads stored configuration. A running skin campaign is not in it, because the campaign plugins only run on the storefront.

</section>

<section class="panel">

## One stylesheet

Every skin uses the same stylesheet: `web/css/app.css`, built on
[`@fylgja/tailwindcss`](https://www.npmjs.com/package/@fylgja/tailwindcss). It compiles the Tailwind utilities
the markup uses and the Fylgja base and components, in one cascade. A skin changes token values, never the
stylesheet.

Other CSS frameworks are a direction, not a current feature. The tokens are plain custom properties any stylesheet can read, but the templates carry Tailwind and Fylgja class names, and no other framework is shipped or tested.

What you can restyle, and where it stops: [Bring your own CSS](/storefront/developer/extending/bring-your-own-css/).

</section>
