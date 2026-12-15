---
title: Skins
description: "What a skin declares, how fonts and the cache are handled, and which skins ship with Nebula Storefront."
template: concept
edition: free
related:
  - /storefront/developer/architecture/theming/
  - /storefront/developer/architecture/skin-tokens/
  - /storefront/developer/architecture/manifest-reference/
---

A skin is the top layer of Nebula Storefront theming: a manifest that bundles token overrides, default variants and layout flags into one appearance a merchant picks in the admin.

A skin is the top layer: a manifest, discovered by its own registry the same way variants are. Each skin manifest declares:

- **token overrides** (merged into the `:root` rule described in [Runtime overrides](/storefront/developer/architecture/theming/#runtime-overrides-no-rebuild)), and
- **default variants** for the four component types, plus feature flags.
- optional **fonts** for the body, heading and accent roles (see below).

Skins are chosen from store-scoped admin configuration at `nebula_storefront/skin/active`, with an empty "theme default" option. Because selection is store-scoped, it is a natural full-page-cache dimension.

## Skin fonts

A skin declares a family per role, and Nebula Storefront sets `--font-body`, `--font-heading` and `--font-accent` from it, preloading the files the skin names:

```json
"fonts": {
    "body": { "family": "Manrope", "fallbacks": ["system-ui", "sans-serif"],
              "preload": ["Vendor_Skin::fonts/manrope-latin-wght-normal.woff2"] },
    "heading": { "family": "Cormorant Garamond", "fallbacks": ["Georgia", "serif"] }
}
```

The font files and their `@font-face` rules ship in the skin module (`web/fonts/*.woff2` and `web/css/module.css`), so nothing loads from a third party. A skin that wants Google Fonts instead names `"stylesheet": "https://fonts.googleapis.com/css2?…"` inside `fonts`; no other host is accepted. Nebula Storefront's `csp_whitelist.xml` allows `fonts.googleapis.com` (style-src) and `fonts.gstatic.com` (font-src) for it, so a strict policy keeps working. A role left out keeps the theme default, and `--font-accent` follows `--font-heading`. A font token set by hand in `tokens` still wins over a declared font.

To have the files fetched for you, add `"provider": "fontsource"` to a role, with optional `weights`, `styles` and `subsets` (defaults 400, `normal`, `latin`), and run `bin/magento nebula:storefront:skin-fonts:download <skin>`. It saves the woff2 files in the skin module's `web/fonts` and writes the `@font-face` rules into its `web/css/module.css`, between two marker comments so a rerun only replaces that block. If you edit the markers so only one is left, the command stops and leaves `module.css` untouched. A weight, style or subset Fontsource does not have fails the command and leaves `module.css` untouched, with the ones it does have in the message. Commit the result. Add `--force` to download files that already exist.

The same run writes a fallback face per family, `Manrope fallback` for Manrope, so text drawn before the webfont arrives takes the same space and the page does not jump when it swaps in. It reshapes a font the visitor already has: the first of your `fallbacks` it knows (Arial, Times New Roman, Georgia, Courier New, Verdana, Tahoma, Trebuchet MS), or the stand in for a generic name (`sans-serif` and `system-ui` become Arial, `serif` Times New Roman, `monospace` Courier New). The metrics come from the font file itself, so nothing is guessed. The download and the measuring are done by Fylgja's Fonts Provider (`fylgja/fonts-provider`). The font token then reads `Manrope, Manrope fallback, system-ui, sans-serif`. Set `"adjustFallback": false` on a role to leave it out; a role whose fallbacks are all unknown (such as `cursive`) gets none.


## Cache safety on switch

The active skin, brand colours, and variant choices are resolved at render time and baked into the full-page-cached shell. A render-affecting configuration change therefore explicitly invalidates **full-page and block cache**, so a store reflects a skin switch immediately rather than serving the previous look until the cache expires.

## Shipped skins

The theme ships two skins:

- **default**: the shipped default, with no token overrides.
- **midnight**: a demo skin, different brand colour, rounder radii, and its own variant selection, to show the system end to end.

Those are not the only skins a store can have. The registry also reads every theme in the fallback chain, so a child theme adds skins, and any module can register one through the `skins` argument of `Nebula\StorefrontCore\Model\Skin\Registry` in its `di.xml`.


## Related

- [Skin tokens](/storefront/developer/architecture/skin-tokens/) lists the banner and component tokens a skin can set.
- [Manifest reference](/storefront/developer/architecture/manifest-reference/) has the skin and variant manifest fields.
- [Theming, tokens, variants & skins](/storefront/developer/architecture/theming/) covers the three layers.
