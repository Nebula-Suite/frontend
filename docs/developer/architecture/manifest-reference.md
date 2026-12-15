---
title: Manifest reference
description: "The skin and variant manifest fields, the shared menu panel flags, and the configuration paths under nebula_storefront."
template: reference
edition: free
related:
  - /storefront/developer/architecture/skins/
  - /storefront/developer/architecture/theming/
---

Skins and variants are plain JSON manifests discovered from the directories of every theme in the fallback chain. Skins can also come from a module (see Shipped skins in [Skins](/storefront/developer/architecture/skins/)). Adding either is a file drop plus a cache flush. Neither needs PHP, a build or a deploy.

```text
src/magento2-theme-storefront/Magento_Theme/templates/
├── skins/        default.json  midnight.json
└── variants/
    ├── header/   classic.json  classic.phtml  ...
    ├── menu/     inline.json   inline.phtml   ...
    ├── footer/   simple.json   simple.phtml   ...
    └── card/     standard.json framed.json    ...
```

Every variant manifest sits beside a `.phtml` of the same name. That co-location is the contract: the registry derives the template path from the key unless the manifest overrides it. List a folder to see what ships today.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-skin-manifest">A skin manifest</a></h3>
<p class="card-body">Every key of a skin.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-shared-menu-panel">The shared menu panel</a></h3>
<p class="card-body">One panel across skins.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-variant-manifest">A variant manifest</a></h3>
<p class="card-body">Variants of a skin.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#configuration-paths">Configuration paths</a></h3>
<p class="card-body">Where it is configured.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## A skin manifest

`midnight.json` is the most complete example in the tree, because it exercises every field.

```json
{
    "key": "midnight",
    "label": "Midnight (indigo brand, rounder surfaces)",
    "default": false,
    "order": 20,
    "tokens": {
        "--color-primary": "#4f46e5",
        "--color-on-primary": "#ffffff",
        "--radius-control": "0.5rem"
    },
    "variants": { "header": "clean", "menu": "inline", "footer": "columns", "card": "framed" },
    "flags": { "monochromeFooterLogo": true },
    "preview": ""
}
```

| Field | Type | What it does |
| --- | --- | --- |
| `key` | string | The stored config value. Must match the filename. |
| `label` | string | What the merchant sees in the admin dropdown. |
| `default` | bool | Used when no skin is selected. Exactly one skin should carry `true`. |
| `order` | int | Sort position in the dropdown, lower first. |
| `kind` | string | Optional. `base` for a skin of its own, `seasonal` for a season or campaign skin. The admin pickers list seasonal skins in their own group. Missing or anything else counts as `base`. |
| `base` | string | Optional, seasonal skins only. The key of the base skin it builds on. Seasonal skins sort by their base skin first, so each base keeps its seasons together. |
| `tokens` | object | Token overrides, merged into the `:root` rule in the `<style>` element. Any token, not only colours. |
| `variants` | object | Default variant per component type. A merchant's explicit choice still wins. |
| `flags` | object | Layout options by name. Each `name: "value"` pair, both lowercase words with dashes, becomes `data-nft-flag-name="value"` on `<html>`, which switches on the Nebula Storefront CSS written for that option. Other entries are ignored. |
| `preview` | string | Optional preview image path for the admin picker. Empty is fine. |

## The shared menu panel

With `nebula/magento2-storefront-pro`, a skin can turn the mega menu panel of every item on the theme default layout into one shared panel: an intro (the item's title and header text), its subcategories as columns of links, and an optional story card. A menu item with an explicit layout (dropdown, mega, cards) keeps it. Without these flags the menu looks as before.

| Flag | Values | What it does |
| --- | --- | --- |
| `menu-panel` | `columns`, `editorial` | Switches the panel on. `editorial` also shows each group's image above its column. |
| `menu-panel-columns` | `1` to `6` | How many link columns. Default 4. |
| `menu-panel-story` | `card` | Adds a story card: the item's menu image with its name, or its first static block when it has no image. |
| `menu-panel-mobile-columns` | `2` | Shows the item's links in two columns in the phone menu. |

## A variant manifest

Variants are smaller than skins: they pick a template and hand it classes. This is `variants/card/framed.json`.

```json
{
    "key": "framed",
    "type": "card",
    "label": "Framed: bordered cards with shadow on hover",
    "default": false,
    "order": 20,
    "classes": { "li": "group flex h-full flex-col card --framed" },
    "preview": ""
}
```

The `classes` object holds the template's named class slots, so a variant can restyle its markup without hard coding a class string in the template. `template` is optional and defaults to `Magento_Theme::variants/<type>/<key>.phtml`. For the footer `owns` key see [Variants](/storefront/developer/architecture/theming/#variants-co-located-component-designs).

## Configuration paths

Everything a merchant can change without a developer lives in the config section `nebula_storefront`, shown in default, website and store view scope. The Nebula admin Stores > Configuration > Nebula > Nebula Storefront screen is generated from `src/magento2-storefront-core/etc/adminhtml/system.xml`, which is the authority for the full field list.

| Path | What it holds |
| --- | --- |
| `nebula_storefront/skin/active` | The active skin, empty for the theme default. |
| `nebula_storefront/appearance/primary_color` and the other `*_color` fields | Brand colours, written as token overrides. No rebuild. |
| `nebula_storefront/appearance/header_background`, `footer_background` | Header and footer background. |
| `nebula_storefront/appearance/dark_mode_default`, `dark_mode_toggle` | Default colour mode and the visitor toggle. |
| `nebula_storefront/components/<type>_variant` | Explicit variant per component type. Options come from the manifests, so a variant you add appears without touching the screen. |
| `nebula_storefront/logo/*` | Dark mode logo, monochrome header and footer logo, footer logo. |
| `nebula_storefront/catalog/*` | Listing and card options, such as `expand_first_filter`, `show_card_swatches` and `show_card_buttons`. Swatches on cards also need core's `catalog/frontend/show_swatches_in_product_list`. |
| `nebula_storefront/speculation_rules/method`, `eagerness` | Link speculation (prefetch or prerender) and how eagerly the browser acts on it. These emit a speculation rules script, so measure on your own catalogue before raising eagerness. |

The standalone checkout keeps its own section, `nebula_checkout`, labelled Checkout (Native) under the same Nebula tab. It is a separate module with no dependency on the theme, so it is configured separately by design.
