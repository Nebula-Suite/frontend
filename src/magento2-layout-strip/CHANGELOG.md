# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack.

## [Unreleased]

## [1.3.0] - 2026-12-13

### Changed

- Version moves with the rest of the storefront stack. No code change.

## [1.2.0]

No changes in this package. The version moves in lockstep with the stack.

## [1.0.0]

First release.

### Fixed

- Commerce and third party email layouts (gift registry, purchase order, RMA) were stripped and lost their
  item tables, because emails were excluded per named module only. `Model\StripRules` takes an
  `excludedFilePatterns` argument (`glob => true`, for every module), and `*_email_*.xml` ships as default.
- A read only generated directory no longer fails the request. A stripped file that cannot be written is
  served from its unstripped source, with one critical log entry per file, and `build` exits non zero.
- The product page no longer carries an empty schema.org Product item on `<body>`. The strip drops the
  body attributes of `Magento_Catalog` `catalog_product_view.xml` through the new
  `Model\Strategy\DropBodyAttributes`, as the old base layout reset did.
- `/swagger` rendered no Swagger UI, because the strip emptied the `swagger_index_index.xml` of `Magento_Swagger`,
  `Magento_SwaggerWebapi` and `Magento_SwaggerWebapiAsync`. Those files now pass through untouched.

### Added

- Versioned rule contract, schema version 1. `Api\RuleProviderInterface::SCHEMA_VERSION` is the version of the
  rule schema (the `StripRules` arguments `excludedFiles`, `keptBlocks`, `excludedFilePatterns`,
  `keptBlocksAnywhere`, `keptShellAttributes`, `moduleModes` and `themeRules`) and of the report JSON. A
  breaking change to either bumps it with a CHANGELOG entry (major release); an added optional key does not.
  Schema 1 is the shape released here.
- `Api\RuleProviderInterface` and the `StripRules` argument `ruleProviders`: a module returns rules at build
  time, for keeps that depend on configuration such as the enabled payment methods. Provider rules layer over
  the di.xml rules in key order, run once per process, and cannot supply `strategies`.
- Report JSON `ruleSchemaVersion`, the rule schema version the report was built with. The report format
  `version` is now 2 for this added key.
- `StripRules` argument `moduleModes`: per module `strip` (default), `pass` (module files untouched) or
  `assetsOnly` (keep structure and blocks, drop only head assets).
- `StripRules` argument `themeRules`: rules keyed by theme code, layered global, parent, child. A child
  replaces a parent entry and switches it off with `false`. Every rule query takes the theme lineage, the
  generated hash includes the theme code and the survival report resolves rules per theme.
- `nebula:layout-strip:build --prune` removes hash directories the build no longer references, for every
  theme or only the named one. The README documents `build` as a deploy step.
- `StripRules` argument `keptBlocksAnywhere`: keep a block by name in every file of every module, for
  blocks core code looks up by name. Empty by default.
- `StripRules` argument `keptShellAttributes`: opt in per file or per block to keep `class` and `template`
  on a `referenceBlock` shell, so a module can swap a renderer without keeping the block. Off by default.
- `nebula:layout-strip:lint` and `Model\StripLint`: four checks on the strip rules (area scoped rules, a kept
  block under a dropped parent, a rule for a module that is not installed, a lost `referenceBlock` swap), non zero
  exit for CI. It checks every qualifying theme with its lineage (`themeRules`), skips modules in `pass` and
  `assetsOnly` mode, and counts `keptBlocksAnywhere` and `keptShellAttributes` as kept.
- `Model\ModuleLayoutStripper`, a decorator on Magento's base module layout file collector. On a
  qualifying storefront theme it swaps each module layout file for a stripped copy that keeps handle
  structure (updates, containers, removals, body and html attributes, head title and meta) and drops
  blocks, UI components and head assets. Page layouts, theme files and override files are untouched.
- `Model\StorefrontThemeMatcher`: a theme qualifies when it or an ancestor is listed in `themeCodes`
  (default `Nebula/Nft`). Only the frontend area is affected.
- `Model\StripRules`: per module and file `excludedFiles`, `keptBlocks` and `strategies`, configurable
  from any module's `di.xml` with strings and booleans only.
- Generated files under `var/nebula/layout-strip`, overridable in `env.php` with
  `nebula/layout_strip/path`. Files are content addressed: an unchanged source is never rewritten, an
  edited one generates a new copy.
- CLI: `nebula:layout-strip:build [theme]`, `nebula:layout-strip:status`, `nebula:layout-strip:clear`.
- CLI: `nebula:layout-strip:report [module] [--theme] [--json]`, per module layout file the blocks the strip
  drops and keeps, and kept block declarations that no longer match the source. The JSON output is sorted
  and versioned (`version: 1`), so CI can diff it.
- CLI: `nebula:layout-strip:diff <module> <file.xml> [--theme]`, the source of one layout file against its
  stripped output, for "why is my block gone".
- Price rendering survives the strip: `product.price.render.default` is kept in `Magento_Catalog`'s
  `default.xml` and `empty.xml`, and every core `catalog_product_prices.xml` passes through untouched.
- Email layouts survive the strip: every core `sales_email_*` file, `wishlist_email_items.xml`,
  `wishlist_email_rss.xml` and `productalert_unsubscribe_email.xml` pass through untouched.
- `/robots.txt` survives the strip: `robotsData` (`Magento_Robots`) and `sitemapRobotsLinks`
  (`Magento_Sitemap`) are kept in `robots_index_index.xml`.

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
