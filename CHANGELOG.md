# Changelog

All notable changes to the Nebula Storefront stack and the Nebula-Suite/frontend monorepo. Format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions of the eight storefront packages move in
**lockstep**, see each package's CHANGELOG.md. Cookie consent, SEO, reviews and the product label bridge
keep their own version lines.

This file is the **aggregate** view: the headline of each release across the whole stack. Per-package
changelogs live in `src/<name>/CHANGELOG.md` and cover that package's changes in detail. Entries before
the consolidation were written for `Nebula-Suite/nebula-storefront` and name its `packages/` paths.

## [Unreleased]

### Changed

- **Nebula-Suite/frontend replaces Nebula-Suite/nebula-storefront.** Every package moved from `packages/<name>` to `src/<name>`, with its history. Composer names, Magento module and theme names, versions and the mirror repositories are unchanged, so nothing changes for a shop. A development checkout's path repository becomes `package-source/*/src/*`.
- **Four packages joined the monorepo**, each imported with its full history, its old repository becoming its read-only mirror: `nebula/magento2-cookie-consent` (`src/module-nebula-cookie-consent`, was the standalone Nebula-Suite/module-nebula-cookie-consent), `nebula/module-seo` (`src/module-nebula-seo`, was Nebula-Suite/module-nebula-seo), `nebula/module-reviews` (`src/module-nebula-reviews`, was Nebula-Suite/module-nebula-reviews) and `nebula/module-product-label-storefront` (`src/module-nebula-product-label-storefront`, published from nebula-admin until now). Their CI runs from this repository's root workflow; issues and pull requests are opened here.

### Fixed

- **The category banner finds the focal position under either of two module names.** With the module under the other name the picture was centred without an error.

## [1.3.0] - 2026-12-13

This is the first public release.

### Upgrading

- **Renamed to Nebula Storefront.** Composer: `nebula/magento2-nft-core` is now `nebula/magento2-storefront-core`, `nebula/magento2-theme-frontend-nft` is `nebula/magento2-theme-storefront`, `nebula/magento2-theme-frontend-nft-child` is `nebula/magento2-theme-storefront-child` and `nebula/magento2-nft-stack` is `nebula/magento2-storefront-stack`. Each new package declares `replace` for the old name. Magento: module `Nebula_NftCore` is `Nebula_StorefrontCore`, theme codes `Nebula/Nft` and `Nebula/NftChild` are `Nebula/Storefront` and `Nebula/StorefrontChild`, config section `nebula_nft` is `nebula_storefront`, commands `nebula:nft:*` are `nebula:storefront:*`. `setup:upgrade` migrates stored config and theme assignments. A child theme must declare `<parent>Nebula/Storefront</parent>`, and code that reads the old config paths, module name or events must follow.
- **PHP and DI names follow the rename (#224).** `Nebula\StorefrontCore\Model\ActiveTheme::NFT` is `ActiveTheme::STOREFRONT` and `isNft()` is `isStorefront()`. The CSP collector `Model\Csp\OffNftBaselineCollector` is `OffStorefrontBaselineCollector`. In `di.xml`, the virtual type `Model\ModuleAsset\NftCssRegistry` is `StorefrontCssRegistry` (constructor argument `moduleNftCss` is `moduleStorefrontCss`), and the item names on the CSP collector pool and the console command pool changed from `nft*` and `siteationNft*` to `storefront*` (for example `nftViteHmr` is `storefrontViteHmr`, `siteationNftBuild` is `storefrontBuild`). Affected: child themes, custom templates and view models that call `isNft()` or `ActiveTheme::NFT`, and modules that reference the old class or item names in their own `di.xml`. The old names are gone, there is no alias. Test env `NFT_*` is `STOREFRONT_*`; the old `NFT_*` names still work.
- **The Pro storefront packages left this repository.** `magento2-storefront-pro`, `magento2-find`, `magento2-checkout-marketing`, `magento2-checkout-skin-shopify` and `magento2-storefront-promotions-calendar` ship from Nebula Pro.

### Changed

- A hex brand colour set in Storefront Appearance now gets a lighter dark mode version when it is below 3:1 on the dark surfaces (a dark red used to measure 1.7:1). A skin's own light and dark pair, or a `light-dark()` value, still wins. The admin also warns when a primary colour fails 3:1 on the page background or surfaces. Clean the config and full page caches after upgrading.

### Removed

- **The Pro storefront packages moved to Nebula Pro.** `magento2-storefront-pro`, `magento2-find`, `magento2-checkout-marketing`, `magento2-checkout-skin-shopify` and `magento2-storefront-promotions-calendar` keep their Composer names and now ship from the Nebula Pro repository. This repository holds the Free storefront only.

### Added

- **The storefront stack now requires `nebula/module-product-label-storefront`,** so every storefront shop gets product labels.

## [1.2.0]

### Added

- **Font picker in Storefront Appearance.** Heading and body fonts per scope from Fontsource, Google Fonts, Bunny Fonts, Fontshare or an uploaded woff2, downloaded and served from `pub/media/nebula/fonts`.
- **Design token export (Pro).** `bin/magento nebula:nft:tokens:export` and an **Export Tokens** button write the stored look as a DTCG resolver file.

### Changed

- **Skin fonts build on Fylgja's Fonts Provider** (`fylgja/fonts-provider`), replacing the hand rolled Fontsource download.

### Fixed

- **Corrupt stored font data no longer breaks the storefront.**
- **Trailing `-default` token names are kept in the generated root CSS.**
- **The token panel is usable at website and store view scope (Pro).**

## [1.0.0]

The first release of the stack. Nothing has been tagged before this, so every package's entry is an initial
release; the highlights below are what a merchant or integrator would actually notice.

### Changed

- **Saving Storefront Appearance shows on the storefront straight away.** Any save in the `nebula_nft` section now cleans the stored storefront pages and block output, at every scope. Before, a save only invalidated the config cache and a stored page could keep the old look for hours.
- **StoreInfo is a Free default.** `nebula/magento2-nft-stack` now requires `siteation/magento2-storeinfo`,
  `siteation/magento2-storeinfo-menus` and `siteation/magento2-storeinfo-usps`, so every Free install gets the
  extra store information fields, the footer menus and the USP rows.
- **The edition badges are complete.** `magento2-layout-strip`, `magento2-theme-frontend-nft-child` and
  `magento2-checkout-storeinfo` are labelled Free, `magento2-checkout-skin-shopify` is labelled Pro.
- **`nebula/magento2-find` is Pro only.** It keeps its `nebula/magento2-nft-pro` require, so a Free shop must not
  require it. The README, stack docs, install guide and licensing record now say so.

### Added

- **Every Siteation StoreInfo field on the storefront.** A notice bar above the header, a footer band with
  address, phones, WhatsApp, e-mail, opening hours and company numbers (VAT, CoC, IBAN), the same details
  above the contact form, and one social row driven by StoreInfo's Socials in every footer variant, Free and
  Pro. The mega footer's sample social marks are gone. StoreInfo's own JSON-LD prints only while Nebula SEO
  prints no Organization, so a page never carries two businesses.
- **Multi-select layered navigation on OpenSearch (`nebula/magento2-find`, off by default).** With the new
  package enabled per store, a filter takes several options (`?color=49,52`) and each facet is counted
  without its own selection, through OpenSearch `post_filter`, so the other options stay visible after a
  pick. Core's price intervals are unchanged. A query modifier pool is the extension point for rules and
  smart filters.
- **Create account link hook.** The sign in page, the header account menu and the home promo panel
  share `Nebula\NftCore\ViewModel\CreateAccountLink`. By default `Registration::isAllowed()` decides
  whether the link shows, so a module that closes registration with a plugin hides it, and
  `Customer\Model\Url::getRegisterUrl()` is the target. A module overrides either from layout with
  `create_account_visible` or `create_account_route`, and keeps the block with `keptBlocks`.
- **Nothing on the storefront needs the GraphQL endpoint.** No package requires a `*GraphQl` module,
  ships a schema, or calls `/graphql`; dynamic data comes from first-class controllers on the `nft`
  route. A store that blocks the endpoint as containment for CVE-2026-75650 loses no feature. Search
  suggestions were the last caller and moved to `nft/search/suggest`.
- **A no-legacy Magento 2 storefront.** No RequireJS, KnockoutJS, jQuery or LESS on any storefront page, and
  no parent theme. Interactivity is Alpine's CSP build, under a strict `script-src` that ships in **enforce**
  mode. A committed test suite asserts both properties on every run.
- **Skins are token sets.** A skin sets token values, default component variants and flags on top of the
  theme's one stylesheet, and switching skins is an admin setting per store view, with no rebuild. The theme
  ships a `default` skin and a `midnight` demo skin.
- **A tokenized UI layer.** Design tokens are plain CSS custom properties that no framework owns, so a skin
  can override any of them; admin-selectable variants cover header, menu, footer and product-card layouts.
- **Three-level header navigation on every menu variant.** `inline`, `left`, `megamenu` and `shop` all
  render top level, children and grandchildren, from a category tree or from a Nebula Menu Manager menu.
  Each template asks `getMenuTree()` for the depth it draws, so depth and markup cannot drift apart. In
  `inline` and `left`, an item whose children have children of their own opens a grouped panel (child as
  heading, its own list beneath, wrapping into columns) instead of the flat dropdown; an item that stops
  at two levels keeps the flat dropdown unchanged.
- **A menu heading is not a link.** A menu item authored with no target (a Nebula `label`, the
  type for a heading that only opens a dropdown) renders as a heading rather than an anchor with
  an empty `href`, which would resolve to the current page. A top-level one renders as a button,
  so its dropdown is still reachable by keyboard.
- **A Vite build** with content-hashed bundles, a manifest contract, and a developer-mode HMR server,
  replacing Magento's `static/version<N>` cache-busting.
- **A standalone checkout** (`nebula/magento2-checkout`) with **zero `siteation/*` dependencies**, a
  single-page Delivery → Payment flow over Magento's service contracts, its own skin model, marketing zones
  and extension seams. It installs on any theme, and a CI job proves it.
- **A layout strip** (`nebula/magento2-layout-strip`) that lets a theme compose from
  nothing, and **strict-CSP tooling** (`nebula/magento2-csp-utilities`) that solves inline scripts under
  full-page cache by content hash rather than nonce.
- **One-command install** through the `nebula/magento2-nft-stack` metapackage.

### Changed

- **BREAKING: guest section snapshot DI is now `sections` on `GuestSectionSnapshot`.** The `Nebula\NftCore\ViewModel\CustomerSectionData` view model is `Nebula\NftCore\ViewModel\GuestSectionSnapshot`, and its `defaultSectionDataKeys` argument is `sections`. Each value is no longer `true` or a JSON string but an item with a `mode`. To migrate a `di.xml`: change the `<type name>` to `Nebula\NftCore\ViewModel\GuestSectionSnapshot`, rename `<argument name="defaultSectionDataKeys">` to `<argument name="sections">`, turn every `<item name="x" xsi:type="boolean">true</item>` into `<item name="x" xsi:type="array"><item name="mode" xsi:type="string">live</item></item>`, and every `<item name="x" xsi:type="string">{"a":1}</item>` into `<item name="x" xsi:type="array"><item name="mode" xsi:type="string">fixed</item><item name="json" xsi:type="string">{"a":1}</item></item>`. The old argument name is not read, so an unmigrated module seeds every section as `{}`.
- **Consolidated nine repositories into this monorepo** with full history preserved (`git subtree add`).
  The `siteation/magento2-nft-devdocs` package dissolved into the root `docs/`, `site/`
  and `dev/` directories. Packages continue to publish to their existing `Siteation/*` repositories via a
  subtree split, so a cross-package change is now one commit and one pull request.
- **The Fylgja skin is no longer "preview".** Its measured coverage gap (58 classes, 87.1%) was closed to
  zero, and it ships as a production skin.
- **Versions are lockstep and tag-driven.** No package declares a `version` field, and intra-stack
  requirements are pinned to `^1.0` so a release cannot resolve a next-major sibling.

### Fixed

- **A whole class of missing-style defects.** Tailwind scanned only files inside the Vite root, so utilities
  used only in a `.phtml` were purged from the shipped bundle, so the styles were absent in production while
  looking correct in source. It caused nine visible defects, including **colour swatches that computed 0×0,
  leaving a shopper unable to pick a colour**. The permanent fix is a content-scan generator that reads
  templates, variant manifests and Alpine bindings.
- **Skin and appearance changes now purge full-page cache**, so a skin switch takes effect immediately
  instead of appearing to do nothing until the cache expired.

### Known limitations

- The checkout is standalone and functional but is not the stack's showcase surface.
- CMS-content JIT utility compilation is designed but not built; it needs an active CMS module.
- The Mollie redirect resolver ships but is **unverified** because the payment account is not yet approved.
- On product-listing and search pages at mobile only, the toolbar wraps to two lines on the default skin and
  fits on one under Fylgja. Both are usable; it is recorded as an open defect, not an accepted difference.
- 74 of 89 tracked module-parity items are complete; the remaining 15 are blocked or out of scope.

### Licensing

The eight Free packages are licensed OSL-3.0 and AFL-3.0 (owner decision, 23 Nov 2026).
The five Pro packages stay `proprietary`; they have since moved to Nebula Pro. The repository root is licensed OSL-3.0 and AFL-3.0 as well.

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
