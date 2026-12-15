# Nebula Layout Strip
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

On a Nebula storefront theme, the layout XML that Magento modules ship for the frontend contributes
structure only. The theme then declares every block itself. On any other theme, and in the admin, nothing
changes.

## Installation

```bash
composer require nebula/magento2-layout-strip
bin/magento setup:upgrade
```

## How it works

Magento collects module layout files through a chain of file collectors. This module decorates the base
module chain (`layoutFileSourceBaseSorted`) for `Magento\Framework\View\Layout\File\Collector\Aggregated`.
For a qualifying frontend theme each collected file is replaced by a stripped copy with the same file name,
so theme files and overrides still replace it as before. Page layouts are not touched.

A stripped file keeps:

| Instruction | Result |
| --- | --- |
| `<update handle>` | kept |
| `<container>` | kept with its attributes and child containers |
| `<block>` | dropped with its children, unless the block is kept |
| `<referenceContainer>` | kept while it still has children or attributes beyond `name` |
| `<referenceBlock>` | `remove="true"` kept as an empty shell; kept whole when the block is kept; otherwise only kept child blocks survive inside a name-only shell, which also keeps `class` and `template` when opted in |
| `<move>` | kept when the element is a container or kept block and the destination is not a stripped block |
| `<remove>` | kept |
| `<head>` | `title`, `meta`, `attribute` and `remove` kept; `css`, `script`, `link`, `font` and other assets dropped |
| `<body>` `<attribute>` | kept |
| `<html>`, `<page layout>` | kept |
| `<uiComponent>`, anything else | dropped |

Containers and blocks for `<move>` are looked up across all module layout and page layout files of the
theme, since a move often targets an element declared elsewhere. A kept block inside a dropped block is
dropped with its parent; keep the parent too.

## Theme matching

A theme qualifies when its code, or an ancestor's, is listed in the `themeCodes` argument of
`Nebula\LayoutStrip\Model\StorefrontThemeMatcher`. The default is `Nebula/Storefront`, so its children qualify too.

## Price rendering

The strip's own `etc/di.xml` keeps `product.price.render.default` and passes every core
`catalog_product_prices.xml` through untouched. Every price box resolves that block by name, and the
price files configure each product type's renderer through `referenceBlock` arguments, so a theme
cannot put either back from its own layout. Without them no price renders.

## Email layouts

Email layouts build their item and totals blocks outside any page the theme declares, so a theme cannot put
them back. The strip's own `etc/di.xml` sets the file name pattern `*_email_*.xml` in `excludedFilePatterns`,
which passes every matching file through untouched whichever module ships it: core `sales_email_*` files,
and Commerce or third party ones such as gift registry, purchase order and RMA emails. Files outside the
pattern, like `productalert_unsubscribe_email.xml`, keep their own `excludedFiles` entry.

## robots.txt

The strip's own `etc/di.xml` keeps `robotsData` (`Magento_Robots`) and `sitemapRobotsLinks`
(`Magento_Sitemap`) in `robots_index_index.xml`. Without them `/robots.txt` is served empty: no custom
instructions and no `Sitemap:` lines. The response is plain text, so no theme layout re-adds the blocks.

## Special cases

The strip's own `etc/di.xml` registers `Model\Strategy\DropBodyAttributes` for `Magento_Catalog`
`catalog_product_view.xml`. Core puts a schema.org Product `itemscope` on `<body>`; the theme declares its
own Product item on the product block, so the one on `<body>` would be a second, empty Product.

Two other special cases of the old base layout reset need no rule here:

1. `Magento_Downloadable` `downloadable_customer_products.xml`: the theme declares the list block and the
   `setHeaderTitle` action itself, so "My Downloadable Products" renders as title and heading.
2. `Magento_InventoryInStorePickupFrontend` `checkout_onepage_success.xml` swaps the template of
   `checkout.success`. On a stripped theme that block is never declared (the strip drops it from
   `Magento_Checkout`, and `Nebula_Checkout` removes it for other themes), so the swap has no target.

## Configuration from other modules

`Nebula\LayoutStrip\Model\StripRules` takes nine arguments. All but `strategies` and `ruleProviders` are strings and booleans only,
so a module can declare them in its `etc/di.xml` without requiring this package. An entry set to `false`
is ignored, which switches off an entry made by another module.

```xml
<type name="Nebula\LayoutStrip\Model\StripRules">
    <arguments>
        <argument name="excludedFiles" xsi:type="array">
            <item name="Magento_Customer" xsi:type="array">
                <!-- Reason this file must pass through untouched -->
                <item name="default.xml" xsi:type="boolean">true</item>
            </item>
        </argument>
        <argument name="keptBlocks" xsi:type="array">
            <item name="Vendor_Module" xsi:type="array">
                <item name="default.xml" xsi:type="array">
                    <item name="vendor.config.block" xsi:type="boolean">true</item>
                </item>
            </item>
        </argument>
        <argument name="excludedFilePatterns" xsi:type="array">
            <item name="*_notice_*.xml" xsi:type="boolean">true</item>
        </argument>
        <argument name="keptBlocksAnywhere" xsi:type="array">
            <item name="vendor.lookup.block" xsi:type="boolean">true</item>
        </argument>
        <argument name="keptShellAttributes" xsi:type="array">
            <item name="Vendor_Module" xsi:type="array">
                <!-- Every block reference in this file -->
                <item name="default.xml" xsi:type="boolean">true</item>
                <!-- Only the named block references in this file -->
                <item name="catalog_product_view.xml" xsi:type="array">
                    <item name="product.info.renderer" xsi:type="boolean">true</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

1. `excludedFiles`: `Module_Name => [file.xml => true]`, passed through untouched.
2. `keptBlocks`: `Module_Name => [file.xml => [block.name => true]]`, blocks that survive with their
   children and arguments, plus the reference shells and moves that carry them.
3. `strategies`: `Module_Name => [file.xml => object]`, an implementation of
   `Nebula\LayoutStrip\Api\LayoutDomStrategyInterface`. It runs after the generic strip and receives the
   stripped document. The pool ships one entry, see Special cases.
4. `excludedFilePatterns`: `glob => true`, a file name pattern matched with `fnmatch` against the files of
   every module, declared or not. A match passes through untouched. Set the pattern to `false` to switch
   it off; a per module `excludedFiles` entry still applies after that.
5. `keptBlocksAnywhere`: `[block.name => true]`, kept in every file of every module, for blocks that core
   code looks up by name wherever they are declared. Each is also treated as kept when judging moves.
   Off by default: nothing is kept anywhere unless declared.
6. `keptShellAttributes`: `Module_Name => [file.xml => true]` for every block reference in the file, or
   `Module_Name => [file.xml => [block.name => true]]` for named references. A matching `<referenceBlock>`
   that is not kept whole keeps its `class` and `template` in its shell, so a module can swap a renderer
   without keeping the block. Off by default: a shell keeps `name` only, and a reference with nothing else
   to carry is dropped.

## Rule providers

A module whose kept blocks depend on configuration, such as the enabled payment methods, implements
`Nebula\LayoutStrip\Api\RuleProviderInterface` and registers it in the `ruleProviders` argument:

```xml
<type name="Nebula\LayoutStrip\Model\StripRules">
    <arguments>
        <argument name="ruleProviders" xsi:type="array">
            <item name="vendor_module" xsi:type="object">Vendor\Module\Model\LayoutStripRules</item>
        </argument>
    </arguments>
</type>
```

`getRules()` returns arrays in the shape of the matching arguments above, for `excludedFiles`, `keptBlocks`,
`excludedFilePatterns`, `keptBlocksAnywhere`, `keptShellAttributes`, `moduleModes` and `themeRules`.
`strategies` cannot be provided and unknown keys are ignored. Provider rules layer over the di.xml rules,
providers in key order, so a provider can switch a di.xml entry off with `false`. Providers run once per
process, on the first rule query, so keep `getRules()` cheap. The generated file hash follows the resulting
rules, so a configuration change produces a new copy on the next build.

## Versioned contract

The rule schema and the report JSON share one version, `Api\RuleProviderInterface::SCHEMA_VERSION`, which the
report prints as `ruleSchemaVersion`. A third party module can depend on schema 1. A breaking change bumps
the version and gets a CHANGELOG entry; adding an optional key does not. The report `version` is the format
of the JSON itself.

## Module modes

`moduleModes` (`Module_Name => mode`) sets how the strip treats every layout file of one module.

| Mode | Effect |
| --- | --- |
| `strip` | The default. Blocks are dropped as described above. |
| `pass` | Every file of the module passes through untouched, like an `excludedFiles` entry for each file. |
| `assetsOnly` | Structure and blocks stay. Only the head assets (`css`, `script`, `link`, `font`) are dropped. Suits a third party module with heavy markup the theme does not replace but whose assets it brings itself. |

An unknown value, or `false`, means `strip`. `kept*` and `strategies` rules have no effect in `assetsOnly`,
since nothing is stripped but the head. The survival report lists a `pass` module as `excluded` and an
`assetsOnly` module as `stripped` with nothing dropped.

```xml
<argument name="moduleModes" xsi:type="array">
    <item name="Vendor_Heavy" xsi:type="string">assetsOnly</item>
    <item name="Vendor_Trusted" xsi:type="string">pass</item>
</argument>
```

## Theme scoped rules

`themeRules` (`theme code => rules`) layers rules over the global ones for one theme and its children. A rule
set takes any of `excludedFiles`, `keptBlocks`, `excludedFilePatterns`, `keptBlocksAnywhere`,
`keptShellAttributes` and `moduleModes`, in the same shape as the global argument. `strategies` stay global.

```xml
<argument name="themeRules" xsi:type="array">
    <item name="Shop/Skin" xsi:type="array">
        <item name="keptBlocks" xsi:type="array">
            <item name="Magento_Catalog" xsi:type="array">
                <item name="default.xml" xsi:type="array">
                    <item name="catalog.compare.link" xsi:type="boolean">true</item>
                </item>
            </item>
        </item>
        <item name="moduleModes" xsi:type="array">
            <item name="Vendor_Heavy" xsi:type="string">pass</item>
        </item>
    </item>
</argument>
```

The rules apply from the root ancestor down: global rules, then the parent theme's, then the child's. A
child entry replaces the parent's entry with the same key, so a child switches a parent rule off by setting
it to `false` (or `strip` for a mode), and keeps everything else the parent declares. A theme that is neither
`Shop/Skin` nor its child never sees these rules. Scoped rules do not make a theme qualify; it still needs
`Nebula/Storefront` as an ancestor (see Theme matching).

## Generated files

Stripped files are generated on demand under `var/nebula/layout-strip`. Set an absolute path in
`app/etc/env.php` to move them:

```php
'nebula' => [
    'layout_strip' => [
        'path' => '/var/www/shared/layout-strip',
    ],
],
```

Each file lives at `<dir>/<theme>/<Module_Name>/<hash>/<file.xml>`, where the hash covers the source
content, the rules for that file in that theme (mode included), the theme code and the stripper version, so
themes with different rules or a different code never share a copy. An existing file is never rewritten, so a cold
layout cache does not touch disk, and an edited source file generates a new copy. `cache:clean layout`
leaves generated files in place.

## Deploying

Where the generated directory is read only at runtime, run the build as a deploy step, after
`setup:di:compile` and before the release goes live:

```bash
bin/magento nebula:layout-strip:build --prune
```

The build exits non zero when it cannot write a file. `--prune` then removes every hash directory the build
did not reference, so copies of edited or removed source files do not pile up. With a theme argument only
that theme's directory is pruned.

When a stripped file is still missing at request time and cannot be written, the request does not fail. The
unstripped source file is served instead and one critical entry per file is logged, naming the file and
pointing at the build. The page then renders with the module's own blocks until the next build.

## CLI

```bash
bin/magento nebula:layout-strip:build [theme]   # generate for qualifying themes, or the named one
bin/magento nebula:layout-strip:build --prune   # also remove generated files no longer referenced
bin/magento nebula:layout-strip:status          # list frontend themes and whether they qualify
bin/magento nebula:layout-strip:report [module] [--theme=<code>] [--json]   # which blocks survive
bin/magento nebula:layout-strip:diff <module> <file.xml> [--theme=<code>]   # source against stripped output
bin/magento nebula:layout-strip:lint            # check the strip rules, non zero exit for CI
bin/magento nebula:layout-strip:clear           # remove generated files
```

## Survival report

`nebula:layout-strip:report` answers "which of my blocks did the strip remove". For every module layout
file of each qualifying theme (or the one named with `--theme`) it compares the source with the generated
output, so it reads what the strip wrote rather than instrumenting it. Files missing from the generated
directory are generated first, as `build` would. Pass a module name to limit the report to that module. Rules are resolved per theme, so a theme scoped rule
shows only in that theme's section.

Without `--json` it prints a table per theme. With `--json` it prints this shape:

```json
{
    "version": 2,
    "ruleSchemaVersion": 1,
    "themes": {
        "Nebula/Storefront": {
            "Magento_Catalog": {
                "catalog_product_prices.xml": {
                    "status": "excluded",
                    "dropped": [],
                    "kept": [],
                    "stale": []
                },
                "default.xml": {
                    "status": "stripped",
                    "dropped": ["catalog.compare.link", "catalog.compare.sidebar", "..."],
                    "kept": ["product.price.render.default"],
                    "stale": []
                }
            }
        }
    }
}
```

| Field | Meaning |
| --- | --- |
| `version` | Format version. It changes only when the shape changes, so a consumer can refuse an unknown one. |
| `ruleSchemaVersion` | Version of the rule schema, see Versioned contract. |
| `themes` | Theme code, then module name, then layout file name. Always an object, also when empty. |
| `status` | `stripped` (rewritten), `excluded` (passes through untouched by `excludedFiles`) or `missing` (kept blocks are declared for a file the theme does not collect). |
| `dropped` | Named `<block>` elements in the source that are gone from the output. |
| `kept` | Named `<block>` elements that survive in the output, through `keptBlocks` or a strategy. |
| `stale` | Names declared in `keptBlocks` for this file that no `<block>` or `<referenceBlock>` in the source carries. |

Every object key and every list is sorted, and a module file collected from both the `base` and the
`frontend` area merges into one entry, so two runs over the same code print identical output and CI can
diff it. Unnamed blocks are not listed, since a keep rule cannot name them.

## Diff for one file

`nebula:layout-strip:diff Magento_Catalog default.xml` answers "why is my block gone" for a single file. It
prints the source against the stripped output for each qualifying theme (or the one named with `--theme`),
both reserialized with the same indentation: removed lines in red with `-`, added lines in green with `+`,
unchanged lines as context. It reads the same source and generated files as the report, and tells you when
the file is excluded or the strip left it unchanged. An unknown module or file name exits with an error.

## Lint

`nebula:layout-strip:lint` checks the rules the installed modules declare and exits 1 when one is broken,
so CI can gate on it. It reads di.xml and layout files from the module directories and merges rules as the
global scope does. The checks run on the global rules and again for every qualifying storefront theme with
its lineage, so `themeRules` (a child switching off a parent entry included) are judged per theme. A finding
that only one theme has starts with `Theme <code>:`. Files of a module in `pass` or `assetsOnly` mode keep
their structure, so `parent-dropped` and `lost-swap` skip them. Each finding names its check:

| Check | Fails when |
| --- | --- |
| `area-scope` | `StripRules` arguments sit in an area scoped `etc/<area>/di.xml`. The build runs in global scope and never merges them, so keep rules in `etc/di.xml`. |
| `parent-dropped` | A kept block sits inside a block that is not kept. It goes with its parent; keep the parent too. |
| `unknown-module` | A rule names a module that is not installed. |
| `lost-swap` | A `referenceBlock` changes a block that is kept in another file, in a file that does not keep it. The strip reduces it to a shell and the change is lost. |

Without a Magento install, `php dev/check-layout-strip.php` in the monorepo runs the same checks over its
packages and the modules the dev harness installs. Rules for modules the harness lacks are listed in that
script as optional. Theme lineages come from the `theme.xml` parents of the themes in the repo.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Siteation. See [LICENSE](LICENSE).

## Source

This repository is a read only mirror, generated from [`packages/magento2-layout-strip`](https://github.com/Nebula-Suite/nebula-storefront/tree/main/packages/magento2-layout-strip). Open changes and issues there.
