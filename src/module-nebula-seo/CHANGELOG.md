# Changelog

## Unreleased

- A grouped product and a dynamic price bundle print the price the page shows in the JSON-LD Offer and
  `og product:price:amount` (#23). They were taxed by the parent's tax class, which they do not have,
  so a store showing prices including tax printed them without it. They are now taxed as their items.
  When the items would show different amounts, the parent has no Offer and no price tags.
- The private URLs robots.txt preset no longer disallows `/catalogsearch/` and `/search/`, so
  crawlers can read the NOINDEX on search results. Filter parameters stay disallowed.
- The popular search terms page (`/search/term/popular/`) prints NOINDEX,FOLLOW, under the same
  Noindex Search Results setting.
- The robots.txt preview shows the AI training crawler groups as soon as Block AI Training
  Crawlers is switched on, before Save.
- The Filter Parameters help text shows `/*&name=` instead of a paragraph sign.

## 1.1.0 (2026-12-14)

- The license changes from proprietary to the dual OSL-3.0 and AFL-3.0 pair the other Free Nebula
  repositories use (#61). `LICENSE.md` and the `composer.json` license fields carry it, and the
  per file "All rights reserved" headers are gone.
- The README has a Third-party software section (#65): no third-party code, fonts, icons or images
  ship with this package, and its runtime requirements are Magento and Nebula packages only.
- Sitemap and robots extensions are on by default (`nebula_sitemap_robots/general/enabled` is `1`),
  and robots.txt lists each store view's generated sitemap (`sitemap/search_engines/submission_robots`
  is `1`). A fresh install used to serve an empty robots.txt and no hreflang until both were switched
  on. A shop that saved `0` keeps `0`. A shop with one store view prints no hreflang.
- `/.well-known/ard.json` serves an Agentic Resource Discovery manifest per store view (#63), so
  the Lighthouse Agentic Browsing audit "ARD manifest is valid" passes. One entry describes the
  store inline: name, summary, URL, locale, currency, indexable top categories, XML sitemaps and
  llms.txt, with two to five sample questions. Off by default (`nebula_sitemap_robots/ard/enabled`),
  like llms.txt.
- The Rich Snippets settings form warns when approved product reviews have no star vote, with their count (#59).
  Such reviews are left out of the Product JSON-LD, and a shop without an active rating for the store
  view never collects a vote, so it printed no review markup and gave no hint why.
- The Product JSON-LD prints `description` on product pages again (#57). Magento_Review clears
  `short_description` on the shared product while it renders the page, before the JSON-LD block, so
  the mapped attribute read empty. `ProductFacts::attributeText()` falls back to the loaded value.
- `Model\ProductFacts` gives the Product JSON-LD facts for a given product and store view: mapped
  description, brand, gtin and mpn text, and the guest price as the page shows it (#53). The JSON-LD
  builder uses it with unchanged output, so a product feed can print the same values.
  `DisplayPrice::amount()` and `currency()` and the mapped attribute getters on `Config` take an
  optional store.
- The AI crawlers registry holds the IP list URLs Anthropic and Amazon publish for their bots, and
  records `no published list` for Meta and ByteDance, which publish none (#54).
- The `magento/module-*` requires are caret bound to the Magento 2.4.9 baseline (for example
  `^102.0` for backend) instead of `*`, so strict `composer validate` passes (#68).

## 1.0.0

- One package, `nebula/module-seo`, with one module, `Nebula_Seo`, made from
  `nebula/module-rich-snippets` and `nebula/module-sitemap-robots` (#1). No change in what a shop
  prints. Code moved to `Nebula\Seo\RichSnippets` and `Nebula\Seo\SitemapRobots`, templates to
  `Nebula_Seo::`. The earlier changelogs stay in those repositories.
- The AI crawlers robots.txt preset is split by purpose (#10). The AI crawlers preset now blocks
  training bots only. ChatGPT, Claude and Perplexity search can still read your shop. Use the per
  bot grid to block a search bot. Shops that had the old preset on are migrated to training blocked,
  search allowed. The bot list lives in `Model\RobotsTxt\AiCrawlers`; `anthropic-ai` is dropped.
- The batch sitemap generation method prints the same hreflang alternates and NOINDEX exclusions
  as the standard method (#24). Its products are recorded from the stream, not read into memory.
- `nebula/module-seo-reviews-bridge` (`Nebula_SeoReviewsBridge`) replaces
  `nebula/module-reviews-rich-snippets-bridge`.
- Deprecated `Nebula_SitemapRobots` shim keeps `Nebula\SitemapRobots\Api\HreflangAlternatesProviderInterface`
  for the Nebula Pro sitemap bridge.
- Search results pages are now NOINDEX,FOLLOW by default. Turn off under Stores > Config > Nebula >
  Sitemap & Robots > Search Results if you rely on indexed search pages (#4). Search, 404 and
  filter rules apply even with the Sitemap & Robots master switch off. One robots pool decides every page's robots
  value and the sitemap's NOINDEX exclusion, with a documented precedence; the CMS 404 page and
  layered navigation URLs with a `price` or `cat` parameter are NOINDEX too. Add a robots source through `Api\RobotsProviderInterface`.
- Every layered navigation filter is NOINDEX,FOLLOW now, not only `price` and `cat`: a URL
  with any filterable attribute's parameter, such as `brand` or `color`, is a filter page (#19).
  Keep chosen attributes indexable under Stores > Config > Nebula > Sitemap & Robots > Layered
  Navigation Filters > Keep Indexable. `Provider\QueryParamProvider` is replaced by
  `Provider\FilterProvider`.
- Upgrade path from the separate packages (#2): the default hreflang provider moved from the shim
  into `Nebula_Seo`, so `Nebula_SitemapRobots` can be disabled, and it now loads after `Nebula_Seo`.
  Data patch `RenameRobotsSourceModel` points `nebula_robots` at the source model in `Nebula_Seo`.
  The README has the upgrade commands.
- A module that adds its own sitemap URLs, such as Find Pro's filter pages, can give them hreflang
  alternates through `Api\SitemapUrlAlternatesProviderInterface` (#46). Nothing changes for products,
  categories, CMS pages and landing pages.
- `twitter:title`, `twitter:description` and `twitter:image` are no longer printed (#30). X reads the
  `og:` tags instead. `twitter:card`, `twitter:site` and `twitter:creator` stay. Tags another module
  sets itself are left alone.
- Open Graph and X card titles and descriptions use the meta title and meta description of the
  product, category or CMS page (the home page included) when set, and the earlier sources when
  empty (#6).
- Settings for `twitter:site` and `twitter:creator` under Social sharing (#6). Both are empty by
  default: `twitter:site` then still comes from the store's X link, `twitter:creator` prints nothing.
- Optional `/llms.txt` per store view in the llmstxt.org format, off by default (#11). Turn on under
  Stores > Config > Nebula > Sitemap & Robots > AI: llms.txt. It lists the indexable top level
  categories, chosen CMS pages, the XML sitemaps and the other CMS pages, and clears from the page
  cache on any category or CMS page save. Search engines ignore the file; it is not a ranking feature.
- Magento's "Use Canonical Link Meta Tag" fields for categories and products now say they are managed by
  Nebula SEO, with a link to Nebula Canonical & Hreflang where that is installed (#18). The fields stay.
- The page head prints hreflang alternates for products, categories and CMS pages (#23), from
  the same provider as the sitemap, plus x-default. Only on a URL that is its own canonical by
  default: a later page (`p` above 1), a filtered listing or a sorted or resized listing (`product_list_order`,
  `product_list_dir`, `product_list_mode`, `product_list_limit`) carries none (#32). Turn that off under
  Stores > Config > Nebula > Sitemap & Robots > Hreflang Alternates > Only on Self Canonical URLs.
  Nothing prints while Nebula Canonical & Hreflang has its hreflang mode enabled, so the head never
  carries two sets. Store codes that are not valid BCP 47 are skipped.
- CI installs a Magento shop with the Nebula sample and two store views (#34). There it runs the unit
  tests that need Magento and the precedence, sitemap hreflang and robots defaults specs.
- Landing pages print the same hreflang alternates in their page head and in the XML sitemap (#25).
  Both come from the store locale provider, so the hreflang scope and x-default settings under
  Sitemap & Robots now apply to landing pages too. The x-default used to be the default store view
  of the whole shop; it is now the configured one, or the website's default store view. With Nebula
  Canonical & Hreflang installed, landing pages keep these alternates until its language graph
  covers landing pages.
- `MageOS_Seo` on Mage-OS 4 yields to Nebula SEO per store view (#40). Where Nebula Sitemap &
  Robots is on, or Pro hreflang is active, the head prints one set of alternates and the sitemap
  carries Nebula's alternates and x-default. Side effect: MageOS rebuild-on-change skips the
  sitemaps of store views where Nebula is on, because Nebula's sitemap serves them. Core cron
  generation is unaffected. Store views with Nebula off keep MageOS_Seo as configured.
- robots.txt Disallows the same filter parameters the `filter` robots rule noindexes (#22): `cat`
  and every filterable attribute, minus Keep Indexable, added to the configured Filter
  Parameters. Each parameter gets `/*?<code>=` and `/*&<code>=` lines, so `colour` doesn't match `base_colour`. A crawler can't read a NOINDEX on a URL robots.txt blocks, so Disallow is the
  crawl control and a kept attribute is neither disallowed nor noindexed.
- Removed `Plugin\CollectCanonicalAsset` and `Model\Hreflang\ProHreflang` (#38). Nebula Pro
  registers its canonical and hreflang through the providers now, so a canonical asset added to the
  page config by another module is no longer turned into a candidate, and the head hreflang no
  longer yields to Pro's own mode. Older Nebula Pro versions need to be updated.
- Category pages without an image take the first listed product's image as og:image, then the store
  logo, so twitter:card is summary_large_image. og:description uses the category meta description, then
  the category description, before the store default (#50).
