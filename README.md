# Nebula SEO

`nebula/module-seo` is the free SEO package for Nebula NFT storefronts on Magento 2. It joins two
earlier packages into one Magento module, `Nebula_Seo`:

| Part | Was | What it does | Details |
| ---- | --- | ------------ | ------- |
| Rich snippets | `nebula/module-rich-snippets` | Server side schema.org JSON-LD (WebSite, Organization, BreadcrumbList, CollectionPage, Product, FAQPage) and Open Graph | [docs/rich-snippets.md](docs/rich-snippets.md) |
| Sitemap and robots | `nebula/module-sitemap-robots` | Hreflang alternates in the sitemap, robots per entity, noindex exclusion, robots.txt presets, HTML sitemap | [docs/sitemap-robots.md](docs/sitemap-robots.md) |
| Canonical | new | One canonical tag per page, whatever modules offer one | [docs/canonical.md](docs/canonical.md) |

It needs the free Nebula admin (`nebula/admin`) and no Nebula Pro package. With Nebula Canonical
and Hreflang (Pro) installed, its bridge feeds the same hreflang set to the sitemap.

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

## Compatibility shim

`code/Nebula/SitemapRobots` is a deprecated module, `Nebula_SitemapRobots`, that keeps only the
old `Nebula\SitemapRobots\Api\HreflangAlternatesProviderInterface`. Bridges written against the
old package (the Nebula Pro sitemap bridge) keep compiling, and their preference still reaches
`Nebula_Seo`. It goes once those bridges move to `Nebula\Seo\SitemapRobots\Api`.

## Output on NFT storefronts

NFT pages render through layout strip. Everything this package prints goes through PageConfig
assets or the `before.body.end` container, never `head.additional`, and its blocks are listed in
`keptBlocks` under `Nebula_Seo`.

## Development

```sh
composer install --working-dir=dev-tools          # phpcs and structural gates (private dev-tools)
dev-tools/vendor/bin/phpcs
composer install --working-dir=dev-tools/unit --no-plugins --no-scripts
dev-tools/unit/vendor/bin/phpunit                 # unit tests without a Magento root
```

The tests excluded in `phpunit.xml.dist` need a Magento root; run them there with this package as a
path repository.
