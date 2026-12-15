# Nebula SEO

> Read-only mirror of [frontend/src/module-nebula-seo](https://github.com/Nebula-Suite/frontend/tree/main/src/module-nebula-seo). Open issues and pull requests there.

`nebula/module-seo` is the free SEO package for Nebula NFT storefronts on Magento 2. It joins two
earlier packages into one Magento module, `Nebula_Seo`:

| Part | Was | What it does | Details |
| ---- | --- | ------------ | ------- |
| Rich snippets | `nebula/module-rich-snippets` | Server side schema.org JSON-LD (WebSite, Organization, BreadcrumbList, CollectionPage, Product, FAQPage) and Open Graph | [docs/rich-snippets.md](docs/rich-snippets.md) |
| Sitemap and robots | `nebula/module-sitemap-robots` | Hreflang alternates in the sitemap and head, robots per entity, noindex exclusion (search results by default), robots.txt presets, HTML sitemap | [docs/sitemap-robots.md](docs/sitemap-robots.md) |
| Canonical | new | One canonical tag per page, whatever modules offer one | [docs/canonical.md](docs/canonical.md) |

Who writes canonical, robots, hreflang, JSON-LD and Open Graph, and which source wins, is on one
page: [docs/precedence.md](docs/precedence.md).

It needs the free Nebula admin (`nebula/admin`) and no Nebula Pro package. With Nebula Canonical
and Hreflang (Pro) installed, its bridge feeds the same hreflang set to the sitemap.

The sitemap and robots extensions (hreflang, robots.txt presets, sitemap alternates) are on by default, and robots.txt lists each store view's generated sitemap. Switch them off under Stores > Configuration > Nebula > Sitemap & Robots. A shop with one store view prints no hreflang.

## Install

```sh
composer require nebula/module-seo
bin/magento setup:upgrade
```

The package `replace`s both earlier packages, so Composer removes them on the same run. Nothing a
shop sees changes: URLs, layout handles, block names, config paths, tables and admin ACL ids stay
as they were, and the data patches carry their old class names as aliases, so they do not run twice.

Reviews from Nebula Reviews reach the Product JSON-LD through the opt-in bridge in this repository,
`packages/module-seo-reviews-bridge` (`nebula/module-seo-reviews-bridge`, module
`Nebula_SeoReviewsBridge`). It replaces `nebula/module-reviews-rich-snippets-bridge`.

## Upgrading from the separate packages

A shop on `nebula/module-rich-snippets` and `nebula/module-sitemap-robots` upgrades in place. Run
these from the shop root, in this order:

```sh
composer require nebula/module-seo
# only if the shop had the reviews bridge
composer remove nebula/module-reviews-rich-snippets-bridge
composer require nebula/module-seo-reviews-bridge
bin/magento setup:upgrade
bin/magento setup:di:compile        # production mode only
bin/magento cache:clean config compiled_config full_page
```

`composer require` removes the old packages itself (they are `replace`d). Run `setup:upgrade`
before `setup:di:compile`: compilation only scans enabled modules, and `Nebula_Seo` is enabled by
`setup:upgrade`. The other order fails with "has not been included in dependency injection
compilation".

`setup:upgrade` also rewrites the stored source model of the `nebula_robots` attribute to the class
in `Nebula_Seo` (patch `RenameRobotsSourceModel`). Without it the product and category edit forms
fail on a class that no longer exists.

After the upgrade `app/etc/config.php` lists these modules (commit that file):

| Before | After |
|---|---|
| `Nebula_RichSnippets` | removed |
| `Nebula_SitemapRobots` | `Nebula_SitemapRobots` (shim, see below) |
| `Nebula_ReviewsRichSnippetsBridge` | `Nebula_SeoReviewsBridge` |
| | `Nebula_Seo` |

## Compatibility shim

`code/Nebula/SitemapRobots` is a deprecated module, `Nebula_SitemapRobots`, that keeps only the
old `Nebula\SitemapRobots\Api\HreflangAlternatesProviderInterface`. Bridges written against the
old package (the Nebula Pro sitemap bridge) keep compiling, and their preference still reaches
`Nebula_Seo`. The default hreflang provider lives in `Nebula_Seo`, so a shop without such a bridge
can disable the shim. The shim goes once those bridges move to `Nebula\Seo\SitemapRobots\Api`.

## Output on NFT storefronts

NFT pages render through layout strip. Everything this package prints goes through PageConfig
or the `before.body.end` container, never `head.additional`, and its blocks are listed in
`keptBlocks` under `Nebula_Seo`. See [docs/precedence.md](docs/precedence.md#output-on-nft-storefronts).

## Development

```sh
composer install --working-dir=dev-tools          # phpcs and structural gates (private dev-tools)
dev-tools/vendor/bin/phpcs
composer install --working-dir=dev-tools/unit --no-plugins --no-scripts
dev-tools/unit/vendor/bin/phpunit                 # unit tests without a Magento root
```

The tests excluded in `phpunit.xml.dist` need a Magento root; run them there with this package as a
path repository.

## Third-party software

Nebula SEO, including `packages/module-seo-reviews-bridge`, ships no third-party code, fonts, icons or images. At runtime it needs only Magento and Nebula packages (see `composer.json`). The Composer projects under `dev-tools/` are development tools and none of their code ships.

## License

Nebula SEO is free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses (see [LICENSE.md](LICENSE.md)). Composer's `license` field is `["OSL-3.0", "AFL-3.0"]`.
