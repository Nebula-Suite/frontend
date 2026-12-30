# Who writes what in the head

One page per output: which class writes it, what wins when several sources offer a value, and
what an NFT storefront needs. The detail pages are [canonical.md](canonical.md),
[sitemap-robots.md](sitemap-robots.md) and [rich-snippets.md](rich-snippets.md).

| Output | Writer | Where it prints |
|---|---|---|
| `<link rel="canonical">` | `Canonical\Model\CanonicalManager` | PageConfig remote asset, in `<head>` |
| `<meta name="robots">` | `SitemapRobots\Model\Robots\RobotsPool`, through `Plugin\Page\ApplyDefaultRobots` | PageConfig robots, in `<head>` |
| Hreflang in the XML sitemap | `SitemapRobots\Model\Sitemap` and `Model\Batch\Sitemap`, from `Api\HreflangAlternatesProviderInterface` | `xhtml:link` per `<url>` |
| Hreflang in the head | `Canonical\Model\Hreflang\HeadAlternates` on product, category and CMS pages; `Nebula_LandingPage` on landing pages | `<link rel="alternate">` in `<head>` |
| JSON-LD | `RichSnippets` blocks (`nebula.richsnippets.*`) | `before.body.end` |
| Open Graph and X cards | `RichSnippets\Plugin\SocialMetaPlugin` | page metadata, in `<head>` |

## Canonical

Exactly one tag per page. Providers and modules offer candidates, the highest priority wins, and
the first candidate wins a tie.

1. `CanonicalCandidate::PRIORITY_OVERRIDE` (200): modules that know better, such as Pro or a
   landing page.
2. `CanonicalCandidate::PRIORITY_DEFAULT` (100): the built in product, category, CMS and home
   providers. Category pages beyond the first keep `?p=N`.

A `canonical` asset that any other module adds to PageConfig becomes a candidate too, so it never
prints a second tag. Core's own canonical flags (`catalog/seo/product_canonical_tag` and
`category_canonical_tag`) are forced off at runtime; their stored values stay as they are.

## Robots

Every source is a provider in `RobotsPool`. Override providers run first, in `sortOrder`, and the
first one with a value wins. Restrict providers then add NOINDEX or NOFOLLOW to that value and
never remove one. `Test/Unit/SitemapRobots/Model/Robots/RobotsPoolTest` pins this order.

| Step | Mode | sortOrder | Provider | Value |
|---|---|---|---|---|
| 1 | override | 10 | landing page record (reserved for the landing page module) | its own robots value |
| 2 | override | 20 | `entity` | the entity's `nebula_robots`, else the page type default (master switch on) |
| 3 | override | 1000 | `store_default` | core's Design > Search Engine Robots default |
| 4 | restrict | 10 | `not_found` | NOINDEX on the CMS 404 page |
| 5 | restrict | 20 | `search` | NOINDEX,FOLLOW on quick and advanced search results and popular search terms |
| 6 | restrict | 30 | `filter` | NOINDEX,FOLLOW on URLs with a filterable attribute or `cat` parameter |

A value set on the page itself wins over the pool: layout XML, Find Pro's filtered category rule,
NFT's 404 rule. The XML sitemap asks the same pool for each entity, so a NOINDEX product is also
left out of the sitemap.

### Search results default

Search results pages and the popular search terms page print NOINDEX,FOLLOW by default, so crawlers
follow their links without indexing them. The opt out is per store view: Stores > Configuration > Nebula >
Sitemap & Robots > Search Results > Noindex Search Results = No
(`nebula_sitemap_robots/search/noindex`). It applies with the master switch off too.

## Hreflang

The sitemap takes its alternates from `HreflangAlternatesProviderInterface`. The default provider
(`StoreLocaleAlternatesProvider`) uses the store view locales with an x-default per website. On a
shop with Pro, a bridge module (`Nebula_SitemapRobotsProBridge`, see
[sitemap-robots.md](sitemap-robots.md#with-nebula-pro-the-bridge)) points the provider at Pro's
language graph, so the sitemap and the Pro head list the same alternates. Single generation, batch generation (cron) and
`nebula:sitemap:generate` print the same set.

Free prints `rel="alternate"` hreflang and x-default in the head on product, category and CMS pages,
from the same provider as the sitemap. It prints only on self canonical URLs by default (a later page
or a filtered listing carries none), set under Nebula > Sitemap & Robots > Hreflang Alternates >
Only on Self Canonical URLs (`nebula_sitemap_robots/hreflang/self_canonical_only`). It stays silent
while Pro's hreflang mode is enabled, so the head never lists alternates twice.

Landing pages (`Nebula_LandingPage`) print the same Free head hreflang as the sitemap row, from the
store locale provider, with or without Pro (Pro's language graph has no landing pages). The x-default
is the configured one, or the website's default store view, no longer the shop's default store view.

### Mage-OS

Mage-OS 4 ships `MageOS_Seo` enabled, which prints its own head hreflang and replaces the sitemap
generator, so a shop would get double head alternates and no sitemap alternates from Nebula.
[PR #41](https://github.com/Nebula-Suite/module-nebula-seo/pull/41) shipped a plugin on
`MageOS\Seo\Model\Config` that stands down per store view where Nebula Sitemap & Robots is on. No need to disable `MageOS_Seo`.

## JSON-LD and Open Graph

JSON-LD prints in `before.body.end`, one block per page type: home, CMS (FAQPage only when the
page uses the FAQ component), category and product. Open Graph and X tags are page metadata, added
right before the head prints, and only for keys no other module has set, so no tag prints twice.
X tags that would only repeat Open Graph are left out.

## Writers from Nebula Pro

Pro adds candidates and providers to the arbiters above, swaps the config one writer reads, and
stores robots and canonical values on landing pages. It never prints a head tag of its own. A CI
gate in nebula-pro (`dev/check-seo-writers.py`) fails when a Pro class writes or decides one of
these outputs and is not named here.

| Class | Output | What it does |
|---|---|---|
| `Nebula\CanonicalHreflang\Model\Seo\CanonicalProvider` | canonical | Override candidate (200) with the Pro canonical, wherever Pro canonical is on |
| `Nebula\FindPro\Model\Seo\FilterCanonicalProvider` | canonical | Override candidate for a filtered category: its own filter path when indexable, the category otherwise |
| `Nebula\CanonicalHreflang\Model\Seo\HreflangAlternatesProvider` | hreflang, head and sitemap | Pro language graph behind `HreflangAlternatesProviderInterface` |
| `Nebula\FindPro\Plugin\Seo\FilterPageHreflang` | hreflang, head only | Plugin on that provider: a filtered category page lists each language's own filter path, or nothing on a noindex page |
| `Nebula\FindPro\Model\Sitemap\FilterSitemapAlternates` | hreflang, sitemap only | Alternates of a listed filter page, by the same rule as the head |
| `Nebula\CanonicalHreflang\Model\Seo\HeadHreflangConfig` | hreflang, head only | Config: replaces the Free config of `HeadAlternates`, so the head prints hreflang while Pro hreflang is on whatever the Free switch says, and Pro's "Only on self-canonical URLs" decides later pages and filtered listings |
| `Nebula\CanonicalHreflang\Model\Seo\SeasonalRobotsProvider` | robots | Override, sortOrder 10: NOINDEX,FOLLOW on a seasonal CMS page at its own URL, never on the configured home page. It runs before `entity`, so it beats the page's own robots value |
| `Nebula\FindPro\Model\Seo\FilterRobotsProvider` | robots | Restrict: NOINDEX,FOLLOW on a filtered category page that is not indexable |
| `Nebula\FindPro\Model\Seo\NoRouteSearchRobotsProvider` | robots | Restrict: NOINDEX,FOLLOW on the search page that answers a dead URL |
| `Nebula\LandingPagePro\Model\ThinPageGuard` | robots, landing pages | Data: stores NOINDEX on a landing page that matches fewer products than its threshold, only over a merchant value left at INDEX, and restores INDEX when the page grows |
| `Nebula\LandingPagePro\Model\Surface\LandingPageAdapter` | robots and canonical, landing pages | Data: the surface editor's save path for a landing page's `robots` and `canonical_mode` |

`SeasonalRobotsProvider` shares override sortOrder 10 with the slot reserved for the landing page
record. They cannot collide: the seasonal provider answers only a CMS page view, the landing page
record only a landing page, so at most one of them has a value on any request.

Pro writes no Open Graph, X card or JSON-LD output.

## Output on NFT storefronts

NFT pages render through layout strip, which removes `head.additional`. The rule for everything
this package prints:

- Head output goes through PageConfig (assets, robots, metadata), never through blocks in
  `head.additional`.
- Body output (JSON-LD, the HTML sitemap) goes in `before.body.end` or `content`, and every such
  block is listed in `keptBlocks` under `Nebula_Seo` in `etc/di.xml`.

A new block that is not in `keptBlocks` renders on Luma and disappears on NFT.

## Upgrade notes

- Search results pages are now NOINDEX,FOLLOW by default. Turn off Noindex Search Results (see
  above) if you rely on indexed search pages.
- Core's product and category canonical flags no longer print anything; the canonical manager is
  the only writer.
- `setup:upgrade` rewrites the stored source model of the `nebula_robots` attribute (patch
  `RenameRobotsSourceModel`). Run it before `setup:di:compile`.
- Run `bin/magento indexer:reindex catalogsearch_fulltext` once after upgrading, so the search
  index drops the `nebula_robots` field.

The full upgrade from the separate packages is in the [README](../README.md#upgrading-from-the-separate-packages).
