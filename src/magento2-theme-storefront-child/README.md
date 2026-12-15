# Nebula Storefront child theme (fixture & starter)
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

The child of `Nebula/Storefront`, kept in the repository for two jobs.

First, it is the inheritance fixture for T-06. Every stack behaviour that resolves "from the
theme" (the layout strip, the Vite manifest, the skin and variant registries, the CMS-JIT
compile input) must treat a child of Nebula Storefront as Nebula Storefront, and this package is what the smoke suite
activates to prove that: one shell and no stock markers with the child active, the parent's
bundle served when the child ships no `web/dist`, and the header variant below listed without
the parent having been touched.

Second, it is the template for building a real child theme. Copy the package, rename the theme
in `registration.php`, `theme.xml` and `composer.json`, and delete the fixture variant.

## What the pieces demonstrate

* `theme.xml` declares `<parent>Nebula/Storefront</parent>`, which is ALL a child needs for the
  stack to apply. The layout strip, skins, variants and the parent's built assets follow
  from the parent declaration; nothing is registered anywhere else.
* `Magento_Theme/templates/variants/header/child-fixture.json` adds a header variant from the
  child (it appears in the admin variant selection alongside the parent's). It reuses the
  parent's `compact.phtml` to stay small; a real child ships its own template beside the manifest
  and names it in `template`, or omits `template` and lets the `<type>/<key>.phtml` convention
  fill it in.
* **Inheritance vs own build**:
  * **Zero build (default)**: a child that ships no `web/dist` serves the parent's Vite bundles.
  * **Own build**: the child ships `web/package.json`, `web/vite.config.ts`, `web/css/source/app.css`
    and `web/ts/*.ts`. It builds the parent's whole stylesheet and all five parent bundles
    (`nft-core`, `nft-catalog`, `nft-customer`, `nft-cart`, `nft-orders`), so minicart, product page
    and account scripts keep working. Your own CSS and scripts go on top.

## Building your own styles

Copy this package to `app/design/frontend/<Vendor>/<theme>` (or install it from `vendor/`), rename
the theme, then:

```bash
cd web/
npm install
npm run build
```

The output is written to `web/dist/` with a Vite manifest that Magento resolves child first through
the theme fallback chain. Commit `web/dist/`, a Composer install has no Node.

How it works:

* `vite.config.ts` finds the parent theme (`vendor/nebula/magento2-theme-storefront`, or the
  monorepo sibling) by walking up from `web/`. Set `NEBULA_STOREFRONT_DIR` when yours is elsewhere.
* `css/source/app.css` imports the parent's `app.css` as `@nebula/storefront/css/app.css`, adds
  `@source` lines for your templates, and ends with your own rules. Edit below that line.
* `ts/*.ts` re-export the five parent entries under the same manifest keys the templates look up.
  Add your own code to one of them, or add a sixth entry in `vite.config.ts`.
* Packages come from this theme's `node_modules`, not the parent's. `web/package.json` carries the
  parent's exact Tailwind pins, and a CI check fails when the two drift.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Siteation. See [LICENSE](LICENSE).
