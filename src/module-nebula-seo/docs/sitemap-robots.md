# Sitemap and robots

The sitemap and robots part of `nebula/module-seo` (module `Nebula_Seo`, code in
`code/Nebula/Seo/SitemapRobots`). It was the separate package `nebula/module-sitemap-robots`. It
extends core Magento_Sitemap and Magento_Robots and does not replace them, so existing sitemap
rows, the cron, the file limits and the admin Generate button keep working.

It needs Magento and the free Nebula admin (`nebula/admin`) only. It pairs with Nebula Canonical
and Hreflang (Nebula Pro) when that is installed, and works the same without it. Which source wins
for robots, canonical and hreflang is summed up in [precedence.md](precedence.md); install and
upgrade steps are in the [README](../README.md).

## Configuration

Stores > Configuration > Nebula > Sitemap & Robots (`nebula_sitemap_robots/*`, ACL
`Nebula_Core::config`).

| Path | Scope | Default | Meaning |
| --- | --- | --- | --- |
| `general/enabled` | store | `1` | Master switch for every Nebula extension of the sitemap and robots output |
| `hreflang/scope` | website | `website` | `website` links the store views of one website, `global` links all of them |
| `hreflang/x_default_store` | website | empty | Store view id used as x-default; empty means the website's default store view |
| `html_sitemap/enabled` | store | `0` | The HTML sitemap page (also needs `general/enabled`) |
| `html_sitemap/url_key` | store | `sitemap` | Its path after the store's base URL |
| `html_sitemap/category_depth` | store | `3` | Category levels listed below the root category; `0` lists none |
| `llms_txt/enabled` | store | `0` | Serves `/llms.txt`; works with the master switch off |
| `llms_txt/summary` | store | empty | The blockquote under the H1; empty uses the Organization description |
| `llms_txt/pages` | store | empty | CMS page identifiers listed under Store Information, in this order |
| `robots_meta/product` | store | empty | Robots meta on product pages; empty keeps the store default |
| `robots_meta/category` | store | empty | Robots meta on category pages; empty keeps the store default |
| `robots_meta/cms_page` | store | empty | Robots meta on CMS pages and the home page; empty keeps the store default |
| `search/noindex` | store | `1` | NOINDEX,FOLLOW on search results pages and the popular search terms page; applies with the master switch off too |
| `robots_txt/block_ai_training` | website | `0` | Adds a group per AI training crawler (and the `__usage_ai-training` opt-out token) that disallows the whole shop. Search and user fetch crawlers stay allowed |
| `robots_txt/ai_bot_<token>` | website | `follow` | Per crawler override: `follow` (the purpose default), `allow` or `disallow`. 18 crawlers, field id is the lower case token with underscores, such as `ai_bot_oai_searchbot` |
| `robots_txt/disallow_private` | website | `0` | Adds a `User-agent: *` group that disallows checkout, account and filter URLs |
| `robots_txt/filter_params` | website | `price,cat,product_list_order,product_list_dir,product_list_mode,product_list_limit` | Extra query parameters the private preset disallows (sorting, page size), a `Disallow: /*?<param>=` and a `Disallow: /*&<param>=` line each. The parameters of the `filter` rule below are added automatically |

The `hreflang/*` values are read only by the default provider. With Nebula Canonical & Hreflang
and its bridge installed, that module's own settings decide the alternates.

## The hreflang seam

Everything in this module that needs alternates asks
`Nebula\SitemapRobots\Api\HreflangAlternatesProviderInterface`:

```php
public function getAlternates(string $entityType, int $entityId, int $currentStoreId): array;
// list<array{store_id: int, hreflang_code: string, url: string, is_x_default: bool}>
```

`$entityType` is `catalog_product`, `catalog_category`, `cms_page` or `nebula_landing_page` (the
`ENTITY_*` constants).
The result includes the current store (self reference), has one entry per hreflang code and per
URL, and is empty when the entity has no URL in the current store. The entity types and the entry
shape are the same as `Nebula\CanonicalHreflang\Model\LanguageGraphProvider::getGraph()`, on
purpose.

### Landing pages

Landing pages (`Nebula_LandingPage`) print the same alternates in their page head and in their
sitemap row. `Plugin\LandingPage\UseSharedHreflang` replaces the landing page's own
`Model\Hreflang::for()`, and `Plugin\Sitemap\RecordLandingPages` maps each landing page sitemap URL
back to its page through the page's url_rewrite. A store view is an alternate when the page renders
there (enabled, assigned, inside its campaign window); a page whose canonical is off or custom has
no alternates.

Both read the `landingPageProvider` argument of `Model\Sitemap\HreflangLinks` and
`Model\Hreflang\LandingPageHeadAlternates`, not the seam's preference, because the Pro language
graph has no landing pages yet. `di.xml` sets it to the store locale provider below, so a Pro shop
keeps landing page alternates. A bridge whose graph knows landing pages overrides both arguments.

### Other sitemap URLs

A module that adds its own sitemap items, such as Find Pro's filter pages, gives them alternates
through `Nebula\Seo\SitemapRobots\Api\SitemapUrlAlternatesProviderInterface`. It gets the store id
and the item URL as core passes it to the row, and returns the alternates in the shape above, an
empty list when the URL is its own but has none, or null when the URL is not its own. Register it
on the `urlProviders` argument of `Model\Sitemap\HreflangLinks`:

```xml
<type name="Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangLinks">
    <arguments>
        <argument name="urlProviders" xsi:type="array">
            <item name="vendor_filters" xsi:type="object">Vendor\Module\Model\Sitemap\FilterAlternates</item>
        </argument>
    </arguments>
</type>
```

These are asked only for a URL with no recorded product, category, CMS page or landing page, in
`di.xml` order; the first answer that is not null wins. The row prints under the same rule as any
other: at least two alternates, plus x-default.

### Default: store locales

`Model\Hreflang\StoreLocaleAlternatesProvider` is the `di.xml` preference.

- **Stores:** every active store view in scope (`hreflang/scope`).
- **Code:** from the store locale, `general/locale/code`: `nl_NL` becomes `nl-NL`, `zh_Hans_CN`
  becomes `zh-Hans-CN` (`Model\Hreflang\HreflangCode`, the same rules as Pro's).
- **URL:** the store's link base URL plus a path (`Model\Hreflang\EntityUrlResolver`). Products
  and categories use their own url_rewrite request path in that store; a store view without one
  gets no alternate. CMS pages use their identifier when Magento's CMS router would serve that page
  for it in that store (`Page::checkIdentifier`), so a page shadowed by another page with the same
  identifier in a store view is not linked there. The store's home page maps to the base URL.
- **x-default:** `hreflang/x_default_store`, else the website's default store view.
- **Collisions:** two store views with one code, or two codes at one URL, keep one entry: the
  current store first, then the x-default store, then the first one found. The kept entry keeps
  the x-default flag of a dropped one.

Limits of the default, which Pro handles:

- CMS pages are linked only to themselves, by identifier. Two different pages that translate each
  other (for example `over-ons` and `about-us`) are not linked. Pro links CMS pages through the
  Nebula Translate registry.
- Store views that share one base URL get the same URL, so the collision rule keeps one of them.
  Pro adds `?___store=` in that case.

### With Nebula Pro: the bridge

When Nebula Canonical & Hreflang is installed, the page head prints its language graph. The
sitemap must print the same set, so a small bridge module replaces the preference:

```xml
<!-- etc/module.xml: sequence Nebula_SitemapRobots and Nebula_CanonicalHreflang -->
<preference for="Nebula\SitemapRobots\Api\HreflangAlternatesProviderInterface"
            type="Vendor\Bridge\Model\CanonicalHreflangAlternatesProvider"/>
```

The bridge returns `LanguageGraphProvider::getGraph()`, except that it returns nothing where Pro's
hreflang mode is off and nothing for a CMS page excluded from hreflang, exactly as Pro's
`ViewModel\HeadLinks` does.

The bridge isn't part of this package, so this package never requires Nebula Pro. A class that
depends on Pro would also break `setup:di:compile` on a shop without Pro. For now the bridge lives
in the De Gouw shop as `Nebula_SitemapRobotsProBridge` (Siteation/degouw, `package-source/Nebula/module-sitemap-robots-pro-bridge`).
It moves to nebula-pro, beside Canonical & Hreflang, through Siteation/nebula-pro#790.

### Writing your own provider

Implement the interface and set a `preference` in your module's `etc/di.xml`, with your module
sequenced after `Nebula_SitemapRobots`. Keep the contract above: include the current store, return
an empty list when the current store has no URL, and mark at most one entry as x-default.

## Hreflang in the XML sitemap

With the master switch on for a store view, its generated sitemap declares the `xhtml` namespace
on the `urlset`. Every `<url>` for a product, a category, a CMS page or the store root then
carries its alternates from the seam:

```xml
<url><loc>https://shop.test/over-ons</loc>…
  <xhtml:link rel="alternate" hreflang="nl-NL" href="https://shop.test/over-ons"/>
  <xhtml:link rel="alternate" hreflang="de-DE" href="https://shop.test/de/ueber-uns"/>
  <xhtml:link rel="alternate" hreflang="x-default" href="https://shop.test/over-ons"/>
</url>
```

- **Output rule:** the same as the Canonical & Hreflang head, so the two agree. Fewer than two
  alternates print nothing. Otherwise the sitemap prints one link per alternate, plus x-default
  pointing at the entry that carries `is_x_default`.
- **How the entity is known:** core sitemap items carry only a URL.
  `Plugin\Sitemap\RecordEntities` records the entity type and id of every URL in
  `Model\Sitemap\EntityIndex` while core collects its items, from the three sitemap resource
  models (`Catalog\Product`, `Catalog\Category`, `Cms\Page`). The batch method streams its
  products from `Catalog\Batch\Product`; `Plugin\Sitemap\RecordBatchProducts` wraps that stream
  and keeps only the product being written in the index. The store root (core's StoreUrl
  item) stands for the store's CMS home page (`web/default/cms_home_page`).
- **Where the links are written:** `Model\Sitemap` is a preference for
  `Magento\Sitemap\Model\Sitemap`. The row and the urlset header are built in protected methods
  that a plugin can't reach. The class overrides only those two methods and leaves splitting, the
  index file and robots.txt to core. `Model\Sitemap\HreflangLinks` builds the links.
- **Both generation methods:** core's batch class (Stores > Configuration > Catalog > XML Sitemap >
  Generation Method, run by the cron observer) extends the standard one by name, so the
  preference above misses it. `Model\Batch\Sitemap` is a preference for
  `Magento\Sitemap\Model\Batch\Sitemap`. Both classes use the trait `Model\Sitemap\HreflangRows`,
  so the admin button, the cron in either method and `nebula:sitemap:generate` print the same
  alternates.
- **Off:** with the switch off, the output is byte for byte core's.

Limits:

- Another module with its own preference for `Magento\Sitemap\Model\Sitemap` or
  `Magento\Sitemap\Model\Batch\Sitemap` conflicts with this one. Only one preference can win.
- Landing pages appear in the batch method only with the `Nebula_LandingPage` module that swaps core's
  batch store URL provider for `BatchStoreUrl` (nebula-admin#80, #77). Without that change the batch
  method lists no landing pages and so prints none of their alternates.
- The seam is asked once per `<url>`. With the default provider, that costs one URL lookup per
  store view in scope.

## Generating from the CLI and the grid

```
bin/magento nebula:sitemap:generate              # every sitemap record
bin/magento nebula:sitemap:generate --store=nl   # one store view, by ID or code
```

The Nebula site map grid shows URLs, Hreflang and Last error next to Last generated, and each
row has a Generate now action. The numbers come from `nebula_sitemap_robots_status`, written at the
end of every run, whether it came from the CLI, the admin, the grid or cron.

### Testing

- Unit: `Test/Unit/Model/Sitemap` and `Test/Unit/Plugin/Sitemap`.
- Agreement: `tests/playwright/sitemap-hreflang.spec.ts` generates the sitemap of two store views
  through the admin. It then compares the `xhtml:link` set of the home page, a CMS page, a category
  and a product, plus a sample of every sitemap, with the `<link rel="alternate">` set in the page
  head. The spec header explains how to run it.

## HTML sitemap page

With `general/enabled` and `html_sitemap/enabled` on for a store view, `<base URL>/<url_key>`
lists the store's categories and CMS pages. No scripts or inline styles: an `<h1>`, then two `<nav>`
landmarks, each labelled by its `<h2>`, with nested `<ul>` lists of links. `view/frontend/web/css/module.css` (NFT's module-asset contract) dresses it from
the theme tokens (`--color-fg`, `--color-muted`, `--color-accent`, `--page-title-*`), so a skin restyles it and the
module holds no colour, not even a fallback.

- **Categories:** active and shown in the menu, below the store's root category, to
  `category_depth` levels, in menu order. A hidden category hides its whole branch.
- **CMS pages:** active pages of the store view, by title, without the home, 404 and no-cookies
  pages. A page for all store views and one for this store view with the same identifier give one link.
- **URL:** `Controller\Router` (sortOrder 35, after the standard router, before URL rewrites and
  CMS) matches the URL key only while the page is on. Then it takes precedence over a CMS page or
  rewrite with that path; when off, that path works as before. The route itself,
  `/nebula_sitemap`, answers 404, so the page has one URL.
- **Cache:** `Block\HtmlSitemap` tags the page with every listed category and page, plus the
  generic `cat_c` and `cms_p` tags, so the full page cache drops it on a save.
- **NFT:** a `Nebula\LayoutStrip\Model\StripRules` keptBlocks entry in `etc/di.xml` keeps the
  block on the NFT storefront. Strings only, so no dependency, and inert on other themes.
- **Labels:** `i18n/` has en_GB, nl_NL, de_DE and fr_FR.

### Testing

- Unit: `Test/Unit/Model/HtmlSitemap` and `Test/Unit/Controller/RouterTest.php`.
- Storefront: `tests/playwright/html-sitemap.spec.ts` checks the h1, the landmarks, the nesting, that the
  page loads no script, the 404 on the direct route, and axe AA contrast for shop mode x OS mode x
  both stores at 1280 and 390. The spec header explains how to run it.

## llms.txt

With `llms_txt/enabled` on for a store view, `<base URL>/llms.txt` serves a plain text file in the
[llmstxt.org](https://llmstxt.org) format. Off, the path answers 404 as before. There is no
`llms-full.txt` and no `.md` page variant.

Search engines ignore the file: Google Search does not read it, no AI vendor states that it reads
it, and most llms.txt files get no requests at all. It ships off by default and is not a ranking
feature; the admin comment says so.

- **H1:** the store name, from the same source as the Organization node (`RichSnippets\Model\StoreIdentity`).
- **Summary:** `llms_txt/summary`, else the Organization description, as one blockquote line.
- **Categories:** the menu categories one level below the store's root category, in menu order.
- **Store Information:** the CMS pages chosen in `llms_txt/pages`, in that order, then the contact
  form when Contact Us is enabled.
- **Sitemap:** every generated XML sitemap of the store view.
- **Optional:** the other active CMS pages, without the home, 404 and no-cookies pages.
- **Indexable only:** a category or CMS page whose effective robots value has NOINDEX (the robots
  pool, through `Api\IndexabilityResolverInterface`) is left out. Only absolute `http(s)` links print.
- **URL:** `LlmsTxt\Controller\Router` (sortOrder 36) matches `llms.txt` only while it is on, so a
  CMS page or rewrite on that path still works when off. The standard route
  (`/nebula_sitemap/llmsTxt`) answers 404.
- **Response:** a raw `text/plain` result, so no layout or theme wraps the file. Public cache
  headers and the `nebula_llms_txt` tag put it in the full page cache for the configured TTL.
  `LlmsTxt\Observer\CleanCache` clears it through `clean_cache_by_tags` (built in cache and
  Varnish) after any category or CMS page save or delete. A config change needs a full page cache
  refresh, as for every page.

### Testing

- Unit: `Test/Unit/LlmsTxt` (builder output, NOINDEX filter, router paths, controller headers).

## Agent manifest (ard.json)

With `ard/enabled` on for a store view, `<base URL>/.well-known/ard.json` serves an
[Agentic Resource Discovery](https://github.com/ards-project/ard-spec) manifest (spec v0.91).
Lighthouse 13.7 checks it as "ARD manifest is valid" under Agentic Browsing, next to the llms.txt
audit. Off, the path answers 404 as before. Like llms.txt it ships off by default: no search
engine or AI vendor states that it reads the file. The legacy `/.well-known/ai-catalog.json` is not
served (Lighthouse scores it lower) and robots.txt gets no `Agentmap:` line, since Lighthouse reads
the well known path when no other signal exists.

- **One entry** per store view, with the artifact inline as `data` (no `url`).
- **identifier:** `urn:air:<host>:<store code>:storefront`. The lowercased host of the base URL is
  the publisher; the store code is percent encoded.
- **displayName:** the store name (`RichSnippets\Model\StoreIdentity`), else the host.
- **type:** `application/vnd.nebula.storefront+json`. ARD accepts an `application/*` extension
  type without registration (an info note in Lighthouse, not a warning).
- **description:** `llms_txt/summary`, else the Organization description. Left out when empty.
- **representativeQueries:** `ard/queries`, one per line, at most five. Fewer than two are topped
  up with "What does <store> sell?", "<category> at <store>" for up to three top categories, and
  "Where can I shop at <store> online?" when there are no categories. Lighthouse warns outside
  two to five.
- **data:** `name`, `url` (base URL), `locale`, `currency` (default display currency), the
  indexable top categories (`name`, `url`), the XML sitemaps, and `llmsTxt` while llms.txt is on.
- **URL:** `Ard\Controller\Router` (sortOrder 37) matches `.well-known/ard.json` only while it is
  on. The standard route (`/nebula_sitemap/ard`) answers 404. A web server rule that denies dot
  directories would block the path before Magento; the demo vhost and Valet pass it through.
- **Response:** a raw `application/json` result with the same cache headers as llms.txt and the
  `nebula_ard` tag. `Ard\Observer\CleanCache` clears it after a category save or delete.

### Testing

- Unit: `Test/Unit/Ard` (entry terms against the ARD identifier grammar, query top up and cap,
  NOINDEX filter, router paths, controller headers).

## Robots meta per page type

Core Magento has one robots value per store view (Content > Design > Configuration > Search
Engine Robots, `design/search_engine_robots/default_robots`). Default Robots Meta in this
module's settings gives product pages, category pages and CMS pages each their own value, per
store view. Empty keeps core's value, so nothing changes until a field is set.

- **The seam:** `Api\RobotsMetaResolverInterface` decides the value for one entity:

  ```php
  public function resolve(string $entityType, int $entityId, int $storeId): ?string;
  // 'NOINDEX,FOLLOW' and so on, or null to leave the page as Magento renders it
  ```

  The entity types are the hreflang seam's `ENTITY_*` constants. The `di.xml` preference is
  `Model\Robots\RobotsPool` (see Robots precedence below). Its entity provider asks
  `Model\Robots\EntityRobotsResolver`, which returns the entity's own `nebula_robots` value and
  otherwise the page type default from `Model\Robots\PageTypeDefaultResolver`.
- **Which entity:** `Observer\RecordRobotsEntity` notes the entity in `Model\Robots\CurrentEntity`
  on the event the controller dispatches once it has loaded it: `catalog_controller_product_init_after`,
  `catalog_controller_category_init_after` and `cms_page_render`. One class serves the three page
  types through virtual types in `etc/frontend/di.xml`, each limited to its own full action name
  (`catalog_product_view`, `catalog_category_view`, `cms_page_view` and `cms_index_index` for the
  home page). The CMS no-route page is left out. The observer only records the entity:
  `PageConfig::setRobots()` calls `build()`, which at that point would generate the layout before
  the product handles and the CMS page's layout update exist.
- **Where it is set:** `Plugin\Page\ApplyDefaultRobots`, a `before` plugin on
  `Magento\Framework\View\Page\Config::getRobots()`, which the head renderer calls after the
  layout is built. Core's `getRobots()` falls back to the store default only when nothing set
  robots on the page. The plugin fills that same gap first, and only that gap.
- **What wins:** anything that sets robots itself keeps its value: a `<meta name="robots">` in
  layout XML, Find Pro's rule for filtered category pages, NFT's noindex on 404 pages.
- **Off:** with the master switch off for a store view, the entity provider has no value. The
  search, 404 and filter rules below still apply.

## Robots precedence

Every robots source is a provider in one pool, `Model\Robots\RobotsPool`, registered in
`etc/di.xml`. `Plugin\Page\ApplyDefaultRobots` asks the pool for the page (store, entity, full
action name, query parameters) and the XML sitemap asks it for each entity, so a NOINDEX product
is also left out of the sitemap.

Override providers run in `sortOrder`; the first one with a value wins:

| sortOrder | Provider | Value |
|---|---|---|
| 10 | Landing page record (reserved, registered by the landing page module) | its own robots value |
| 20 | `entity` | the entity's `nebula_robots`, else the page type default (master switch on) |
| 1000 | `store_default` | core's Design > Search Engine Robots default |

Restrict providers then tighten that value. They add NOINDEX or NOFOLLOW and never remove one:

| sortOrder | Provider | Adds | When |
|---|---|---|---|
| 10 | `not_found` | NOINDEX | the CMS 404 page (`cms_noroute_index`) |
| 20 | `search` | NOINDEX,FOLLOW | quick and advanced search results and the popular search terms page, unless Search Results > Noindex Search Results is No for the store view (default Yes) |
| 30 | `filter` | NOINDEX,FOLLOW | any URL with a non empty `cat` parameter or a parameter named after a filterable attribute (Filterable in layered navigation or in search results, `price` included), unless every such attribute on the URL is in Layered Navigation Filters > Keep Indexable for the store view (default empty) |

A value set on the page itself still wins over the pool: layout XML, Find Pro's filtered
category rule, NFT's 404 rule. `Test/Unit/SitemapRobots/Model/Robots/RobotsPoolTest` pins this
order.

Register a provider in the global `etc/di.xml` of your module, never in an area `etc/frontend/di.xml`.
Magento does not merge an array argument across areas: a `providers` array in the frontend area
replaces the whole global list there, so the search, filter, 404 and entity providers stop running
and a search results page prints INDEX,FOLLOW with no canonical. `RobotsPoolRegistrationTest` guards
this module; a module that adds providers elsewhere needs the same care.

To add a source, implement `Api\RobotsProviderInterface` and add it to the pool:

```xml
<type name="Nebula\Seo\SitemapRobots\Model\Robots\RobotsPool">
    <arguments>
        <argument name="providers" xsi:type="array">
            <item name="landing_page" xsi:type="array">
                <item name="provider" xsi:type="object">Vendor\Module\Model\LandingPageRobots</item>
                <item name="mode" xsi:type="string">override</item>
                <item name="sortOrder" xsi:type="number">10</item>
            </item>
        </argument>
    </arguments>
</type>
```

- **Not searchable, by design:** the `nebula_robots` select is read from EAV, never from search.
  `etc/di.xml` adds it to the `excludedAttributes` of core's `StaticField` field provider, so it
  adds no `nebula_robots_value` field to the OpenSearch product mapping or to the search
  suggest fields. A stale index that lacked the field used to throw `No mapping found for field
  [nebula_robots_value]` from the suggestions. `AddRobotsAttributes` and the
  `InvalidateSearchIndexForRobots` patch invalidate `catalogsearch_fulltext` once; run
  `bin/magento indexer:reindex catalogsearch_fulltext` after upgrading.

### Testing

- Unit: `Test/Unit/Model/Robots`, `Test/Unit/Observer` and `Test/Unit/Plugin/Page`.
- Shop: `tests/playwright/robots-meta-defaults.spec.ts` saves the category default for a store
  view through the admin and checks that category pages change and the home page, a CMS page and
  a product don't. It removes the setting again. The spec header explains how to run it.

## robots.txt presets

Core serves `/robots.txt` from Content > Design > Configuration > Search Engine Robots (the custom
instructions, per website) and adds a `Sitemap:` line per generated sitemap when Stores >
Configuration > Catalog > XML Sitemap > Search Engine Submission Settings allows it. This module
keeps both and adds presets after the custom instructions. The Nebula > Sitemap & Robots >
robots.txt group sets them per website.

- **AI crawlers:** the registry in `Model\RobotsTxt\AiCrawlers` lists 18 crawlers by purpose:
  search (OAI-SearchBot, Claude-SearchBot, PerplexityBot, meta-webindexer, Amzn-SearchBot),
  user fetch (ChatGPT-User, Claude-User, Perplexity-User, meta-externalfetcher, Amzn-User) and
  training (GPTBot, ClaudeBot, CCBot, Google-Extended, Applebot-Extended, meta-externalagent,
  Amazonbot, Bytespider). Training is allowed by default. The `block_ai_training` switch adds one
  `Disallow: /` group per training crawler plus the shared `__usage_ai-training` group, so search
  and user fetch crawlers are never blocked by it. Each crawler can also be set to Allow or
  Disallow on its own. A Disallow on a search or user bot, or on a training bot while the switch is
  off, gets its own group. An Allow on a training bot gets its own `Allow: /` group, which replaces
  the `User-agent: *` rules for that bot. Some user fetch bots ignore robots.txt (marked in the
  admin table). The old `block_ai_crawlers` value is migrated to `block_ai_training` by
  `Setup\Patch\Data\SplitAiCrawlerPreset`.
- **Checkout, account and filter URLs:** a `User-agent: *` group with `/checkout/`,
  `/customer/` and two lines per filter parameter (`/*?<param>=` and `/*&<param>=`, so `colour` never matches `base_colour`): the configured
  ones plus every parameter the `filter` robots rule watches (`cat`, filterable attributes), minus
  Layered Navigation Filters > Keep Indexable. A website with several store views disallows only
  what every one of them watches, so a parameter any view keeps indexable stays fetchable. A
  crawler cannot fetch a disallowed URL, so it never reads the NOINDEX on filtered pages there, and
  a search engine can still list such a URL from links to it. Crawlers merge groups for the same user
  agent (RFC 9309), so this adds to the custom instructions' own `User-agent: *` group. Search result
  pages are not disallowed, so crawlers read their NOINDEX. Off by default.
- **How it's served:** `Plugin\Robots\AppendPresets` on `Magento\Robots\Model\Robots::getData()`
  (frontend area) calls `Model\RobotsTxt\Presets::compose()`. When the master switch is off for
  the website (website-scope value), the core value is returned unchanged. When it's on, trailing
  blank lines of the custom instructions are trimmed and each enabled preset follows after one
  blank line.
- **Preview:** the Preview field renders the file the website in the scope switcher serves (the
  default website at default scope). It's built from the same `Presets::segments()` and the same
  `Sitemap:` rule as core (`Model\RobotsTxt\SitemapLinks`). Every preset is in the markup and the
  disabled ones are hidden, so switching a preset shows its effect at once, before Save. A change
  to the filter parameters shows after Save.
- **Sitemap URL check:** each `Sitemap:` URL is requested once when the section opens
  (`Model\RobotsTxt\UrlCheck`, 5 s timeout). Anything but a 200, a redirect included, shows a
  warning under the preview. A sitemap row whose file was never generated, or whose path is under
  `/pub/` on a shop served from `pub/`, is the usual cause.

Limits:

- The preview reads saved values for the custom instructions and the filter parameters.
- The check runs from the server, so a shop that can't reach its own URL (DNS, a self-signed
  certificate) warns although crawlers get the file.

### Testing

- Unit: `Test/Unit/Model/RobotsTxt`, `Test/Unit/Plugin/Robots` and `Test/Unit/Model/ConfigTest`.
- Preview equals served: `tests/playwright/robots-preview.spec.ts` compares the preview of each
  website with its `/robots.txt` and checks that a toggle shows before Save. The spec header
  explains how to run it.

## Development

See the [README](../README.md#development). Unit tests for this part are in
`code/Nebula/Seo/Test/Unit/SitemapRobots`.

## License

Free and open source under OSL 3.0 and AFL 3.0, see [LICENSE.md](../LICENSE.md). Security reports: see `SECURITY.md`.
