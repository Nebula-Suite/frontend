# Nebula_RichSnippets
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Standalone](https://img.shields.io/badge/Edition-Standalone-4F46E5)

Server side schema.org JSON-LD for a Nebula NFT storefront. No JavaScript, no RequireJS, no
`x-magento-init`: every type is one `<script type="application/ld+json">`, printed with the page and
stored with it in the full page cache.

Standalone: it needs the free Nebula admin framework (`nebula/admin`) for its settings form and no
Nebula Pro package. Ported from `Siteation_RichSnippets` (De Gouw), which it replaces one to one; see
[Migrating from Siteation_RichSnippets](#migrating-from-siteation_richsnippets).

| Type | Page | Source |
| --- | --- | --- |
| `WebSite` + `SearchAction` | home (`cms_index_index`) | store name (or `organization/name`) and base URL; search target `catalogsearch/result/?q={search_term_string}` (Nebula Find's results page) |
| `Organization` / `LocalBusiness` / `HardwareStore` / `WholesaleStore` / `Store` | home | `Api\StoreDetailsInterface` (see [Store details](#store-details)): name (unless `organization/name` is set), optional `description` setting, address, phone, e-mail, `contactPoint` rows (see [Contact points](#contact-points)), `location` list (see [Locations](#locations)), opening hours (LocalBusiness types only), socials as `sameAs`; logo from `design/header/logo_src` under `media/logo/` via `Model\LogoUrl`, else the theme's `images/logo.svg` |
| `BreadcrumbList` | category, product | the page's own `breadcrumbs` block |
| `CollectionPage` + `ItemList` | category | the page's own `category.products.list` block: one `ListItem` (`position`, `url`) per product the grid shows, in the grid's order; positions count on across pages (page 2 at 24 per page starts at 25). No names or prices. Nothing is printed when the list block did not render (a static block only category) |
| `FAQPage` | CMS pages and home, only when the page uses the FAQ block editor component | the visible questions of every FAQ component on the page, one node; see [FAQ component](#faq-component) |
| `Product` (+ `Offer`) | product | name, sku, description attribute, images (see [Product images](#product-images)), url, brand attribute, GTIN, MPN, model, colour and material attributes, certifications (see [Certifications](#certifications)); a configurable is a `ProductGroup` with `hasVariant`, grouped and bundle items are `isRelatedTo` (see [Variants and items](#variants-and-items)); Offer see below, with `hasMerchantReturnPolicy` per country (see [Return policies](#return-policies)); `aggregateRating` and `review` see [Reviews](#reviews). Not printed when the node would have none of an Offer, `review` or `aggregateRating` (see [Price policy](#price-policy-commerce365-b2b)) |

It also prints Open Graph and X (Twitter) card tags in `<head>` on the home, CMS, category and product
pages; see [Social sharing tags](#social-sharing-tags).

## Installation

```bash
composer require nebula/module-rich-snippets
bin/magento module:enable Nebula_RichSnippets
bin/magento setup:upgrade
```

The repository is private: add it as a VCS repository, or as a path repository from a clone (De Gouw
uses `nebula-src/module-nebula-rich-snippets`).

## FAQ component

With Nebula CMS (Nebula Pro) installed, the block editor offers an **FAQ** component
(`view/adminhtml/component/richsnippets_faq.json`) holding **FAQ question** items (question and
answer). It renders the same native `<details>` markup and classes as Nebula CMS's disclosure list, so
the skin styles both alike. `Model\Schema\FaqPageBuilder` reads the stored page tree and prints one
`FAQPage` for all FAQ components on the page; a page without one prints nothing, and a plain disclosure
list never counts as an FAQ. Hidden components and questions are skipped. Answers keep only the HTML
Google reads (`FaqPageBuilder::ANSWER_TAGS`). Switch: `faq/enabled` (Marketing > Rich Snippets > FAQ).

Without Nebula CMS the component is not offered and the builder finds nothing; `Nebula_Cms` is only a
soft sequence. FAQ components inside a CMS block (not the page itself) are not read.

## Store details

The WebSite and Organization nodes get the store's details from `Api\StoreDetailsInterface`. The default,
`Model\StoreDetails\ConfigStoreDetails`, reads config at store view scope:

| Value | Config path |
| --- | --- |
| name, phone, street, city, region, postcode, country | `general/store_information/*` (Stores > Configuration > General > Store Information) |
| e-mail | `trans_email/ident_general/email` |
| opening hours | `siteation_storeinfo/opening_hours/enabled` + `daily_hours` (per-day table), else `general/store_information/hours` when it already reads like `Mo-Fr 08:00-17:00` |
| socials (`sameAs`) | `siteation_storeinfo/socials/<network>`, a URL or a handle (the handle gets the network's URL prefix) |

The `siteation_storeinfo/*` paths are the ones Siteation StoreInfo (`siteation/magento2-storeinfo`) writes.
Only the config is read, so StoreInfo is optional: without it those values are simply empty. To take
the details from somewhere else (a Nebula Pro store locator, a PIM), add a `preference` for
`Nebula\RichSnippets\Api\StoreDetailsInterface` in your module's `etc/di.xml`.

## How it hooks into NFT

- Each page handle (`cms_index_index.xml`, `catalog_category_view.xml`, `catalog_product_view.xml`)
  adds one `Magento\Framework\View\Element\Template` block to `before.body.end`, with the
  `Nebula\RichSnippets\ViewModel\JsonLd` view model and a `schemas` array argument naming the types
  for that page.
- `Nebula_LayoutStrip` drops every module layout block on an NFT theme. The three blocks are listed in
  `keptBlocks` on `Nebula\LayoutStrip\Model\StripRules` in `etc/di.xml`, the same way
  `Nebula_CookieConsent` keeps its banner. `head.additional` is stripped on NFT, which is why the
  scripts sit at the end of the body; Google reads JSON-LD anywhere in the document.
- On a shop with Siteation StoreInfo, its own `Store` block (`storeinfo.schema`) stays stripped on NFT,
  so there is no second Organization.
- NFT's PDP template carries `itemscope Product` microdata (name, brand, and an `offers` block only when
  a price renders). It would double the JSON-LD Product, so a child theme's (De Gouw's) `Magento_Catalog/layout/catalog_product_view.xml` sets the
  `schema_microdata` argument of `product.info` to false, the switch NFT's `product/view.phtml` provides.

## Product images

`Model\Schema\ProductImages` fills the Product's `image` from the product's media gallery
(`media_gallery['images']`), as absolute URLs under `media/catalog/product/`, sorted by gallery position.
Images hidden from the product page at the store view (`disabled`), video entries and duplicates are
left out. Without a usable gallery entry the base image is used. One image prints as a string, several
as a list, at most `maxImages` (an argument of `Model\Schema\ProductImages` in `etc/di.xml`, default 10;
change it with a `type` argument in your own module's `etc/di.xml`).

## Social sharing tags

`Plugin\SocialMetaPlugin`, a `beforeRenderMetadata` plugin on `Magento\Framework\View\Page\Config\Renderer`
(`etc/frontend/di.xml`), adds `og:*` and `twitter:*` page metadata right before the head prints. Page
metadata renders in `<head>` on any theme, and NFT's layout strip does not touch it.

| Tag | Home | CMS page | Category | Product |
| --- | --- | --- | --- | --- |
| `og:type` | `website` | `website` | `website` | `product` |
| `og:title` | page title (without prefix/suffix) | page title | page title | product name |
| `og:description` | meta description | meta description | meta description, else the category description (200 characters) | `product/description_attribute` (200 characters) |
| `og:image` | logo, when it is a raster image | logo, when it is a raster image | category image | base image |
| `og:url` | base URL | page URL | category URL | product URL |
| `og:site_name`, `og:locale` | store name ([Store details](#store-details)), `general/locale/code` | same | same | same |
| `product:price:amount`, `product:price:currency` | | | | guest price from the price index (two decimals), base currency |
| `twitter:card` | `summary_large_image` with an `og:image`, else `summary` | | | |
| `twitter:site` | the X account of the shop setting (stored as `@name`, inherited from the Default Values), else the `@handle` of an x.com or twitter.com link in the store's social links | | | |
| `twitter:creator` | the X account of the author setting (stored as `@name`, inherited from the Default Values), else not printed | | | |

Only missing tags are added. X reads `og:title`, `og:description` and `og:image` when its own tags are missing, so no
`twitter:title`, `twitter:description` or `twitter:image` is printed. The plugin runs after every observer and controller, so a module that sets its own tags keeps
them: on De Gouw, `Siteation_Seo` sets the product `og:*` tags, and Nebula
Landing Pages set their own. Metadata is keyed by name, so a tag is never printed twice. The
`product:price:*` tags (Nebula-Suite/module-nebula-rich-snippets#9) come from `Model\GuestPrice`, never
the request's price, so a B2B price cannot reach cached HTML. They follow the JSON-LD Offer: none when `product/offer_mode`
is `never`, or `auto` while Commerce365 hides prices for guests (De Gouw), or when the product has no guest price. Magento
prints only `og:` keys as `<meta property>`, so `afterRenderMetadata` rewrites these two from `name` to `property`,
which Facebook reads. An SVG logo is left out, because Facebook, LinkedIn and X do not
render SVG share images; a CMS page without a raster logo gets a `summary` card. Switch: `social/enabled`.

To change a value, set the tag yourself as page metadata (`$pageConfig->setMetadata('og:image', $url)`) from an
observer or controller of your own module; the plugin then leaves it alone.

## Price policy (Commerce365, B2B)

The Offer never uses the product's price info in the request context. Commerce365's
`Plugin/ProductPrice` swaps in the Business Central price for a logged-in customer, and the full page
cache varies by customer group, not by customer, so a B2B price in the HTML could be cached and served
to someone else.

`Model\GuestPrice` reads `min_price` (falling back to `final_price`) from `catalog_product_index_price`
for customer group 0 (NOT LOGGED IN) and the current website, through `PriceTableResolver`, so price
index dimensions work too. The price is in base currency, as indexed (tax as the catalog stores it).

Offer mode:

- `auto` (default): an Offer only while guests can see prices, i.e. when
  `commerce365config_general/b2b_pricing/hide_prices_guest` is off for the store view. Without
  Commerce365 the path is absent and prices count as visible. Google requires the structured price to
  match the visible one, so this is the only safe default.
- `always`: an Offer whenever the guest index has a price above zero.
- `never`: Product without `offers`.

Without an Offer the Product node needs reviews: Google's product snippet rules want an Offer, a
`review` or an `aggregateRating` on every Product, and the Rich Results Test reports a Product with none
of them as an invalid item. So a product page with no Offer and no reviews prints no Product node at all
(#41); the other types on the page (BreadcrumbList and so on) still print. With guest prices hidden, as
on De Gouw, review stars are the only product rich result a page can get.

The Offer has `price`, `priceCurrency`, `priceValidUntil` (today in the store's timezone plus the
configured days), `itemCondition`, `url` and, when switched on, `availability` (`InStock` when the
product is salable). Availability is an Offer property, so without an Offer it is not printed.
Configurable, grouped and bundle products: see [Variants and items](#variants-and-items).
With [shipping details](#shipping-details) configured it also gets `shippingDetails`.
With return policies configured it also carries `hasMerchantReturnPolicy`.

## Certifications

`Model\Schema\ProductCertifications` adds `hasCertification` to the Product: one `Certification`
per value of the attribute set in `product/certification_attribute` (one for a text or select
attribute, one per option of a multiselect, at most 10, empty and repeated labels dropped). The
value's store label is the `name`. `issuedBy` is an `Organization` named after the first entry of
`product/certification_issuers` (comma separated) that occurs in that label as a whole word, ignoring
case; without a match the Certification has no `issuedBy`. A Yes/No attribute prints nothing.
Nothing is mapped by default.

```json
"hasCertification": [{
  "@type": "Certification",
  "name": "FSC Mix 70%",
  "issuedBy": {"@type": "Organization", "name": "FSC"}
}]
```

**De Gouw mapping:** Certification attribute `certificaat`, issuers `FSC, PEFC`, at the Default
Values. De Gouw has three attributes on the same 287 + 43 sheets (De Gouw and Garnica websites):

| Attribute | Values | Use |
| --- | --- | --- |
| `certificaat` (select) | `FSC 100%`, `FSC Mix 70%`, `FSC Mix Credit`, `100% PEFC Certified`, `70% PEFC Certified` | the mapping: readable names on every store view, issuer in the name |
| `cert_body` (select) | admin `FSC_TRANS`, `PEFC_TRANS`; store label `FSC®`, `PEFC` on store view 1 only | not mapped: the other store views would print `FSC_TRANS` |
| `certificering` (select) | `FSC70`, `FSC100`, `PEFC70`, `PEFC100`, `FSC MIX` | not mapped: codes, same information as `certificaat` |

A new option label on `certificaat` is printed as it is; add its issuer to the list if it names a new one.

## Reviews

The Product node gets `aggregateRating` and up to five `review` nodes (newest first) from
`Api\ReviewSourceInterface`. The default, `Model\Reviews\NativeReviewSource`, reads Magento's own
product reviews for the store view: approved ones only, never pending or rejected. The aggregate is
Magento's summary (`review_entity_summary`): `reviewCount` is the number of approved reviews and
`ratingValue` their average vote on a 1 to 5 scale (Magento stores it as a percentage, 20% per star).
`Model\ProductReviews` turns that into the nodes and adds them to the Product node. A configurable's
`ProductGroup` carries the parent's own reviews, the ones its product page lists; the variants' reviews
are not rolled up into it.

Google's review snippet rules decide what prints:

- Nothing at all without at least one approved review with a rating. No empty or zero ratings.
- Only while `nebula_richsnippets/reviews/enabled` is on (it is off by default, opt in) **and** Magento's "Enable Reviews"
  (`catalog/review/active`, Stores > Configuration > Catalog > Catalog > Product Reviews) is on for
  the store view. Markup must describe reviews the page shows; with Magento reviews off, it shows none.
- A review without a rating, without an author name or with a rating outside 1 to 5 is left out.
- Reviews only go on the Product, never on the Organization: ratings a business publishes about
  itself are self-serving and Google ignores them.

### Setup checklist

1. Review markup is off by default. Switch it on in the Rich Snippets admin form, section Reviews.
   `bin/magento config:set nebula_richsnippets/reviews/enabled 1` is refused ("path doesn't exist"):
   the settings live in a Nebula JSON form (`view/adminhtml/form/nebula_richsnippets.json`) and have no
   `system.xml` field, so use the admin form.
2. Magento's `catalog/review/active` must be on for the store view too.
3. Ratings must be assigned to the store view (Stores > Rating, Visibility, which fills `rating_store`).
   Without that, Magento's review aggregate stays 0 and no `aggregateRating` prints.
4. At most five reviews print per product (`ProductReviews::MAX_REVIEWS`, a constant, not a setting).

Approving or editing a review cleans the product's cache tag, so the cached product page picks it up.
The theme must actually show the reviews on the product page; this module only prints the markup.

To read reviews from another provider (Trustpilot, Kiyoh, a PIM), implement
`Nebula\RichSnippets\Api\ReviewSourceInterface` and add a `preference` for it in your module's
`etc/di.xml`. Return the same data for every visitor and only reviews the page shows.

## Configuration

**Marketing > Rich Snippets** (`nebula_richsnippets/settings/edit`, ACL
`Nebula_RichSnippets::config` under Marketing > SEO & Search). A Nebula JSON form
(`view/adminhtml/form/nebula_richsnippets.json`) with a store switcher: the Default Values or one
store view. An empty value ("Use the value one level up") deletes the row at that scope, so the level
above applies, finally `etc/config.xml`.

| Path `nebula_richsnippets/…` | Default | |
| --- | --- | --- |
| `general/enabled` | 1 | master switch |
| `website/enabled`, `website/search_action` | 1, 1 | WebSite and its SearchAction |
| `organization/enabled` | 1 | |
| `organization/name` | empty (the store information name) | "Name in structured data": the name of both WebSite and Organization, up to 120 characters |
| `organization/description` | empty (none) | "Description in structured data": the Organization `description`, up to 300 characters |
| `organization/type` | `WholesaleStore` | `Organization`, `LocalBusiness`, `HardwareStore`, `WholesaleStore`, `Store` |
| `organization/contact_points` | empty (none) | "Contact points": JSON list of rows, see [Contact points](#contact-points) |
| `organization/return_policies` | empty (none) | "Return policies": JSON list of rows, one per country, see [Return policies](#return-policies) |
| `organization/socials` | 1 | StoreInfo socials as `sameAs` |
| `breadcrumbs/enabled` | 1 | |
| `category/enabled` | 1 | CollectionPage with the ItemList on category pages |
| `social/enabled` | 1 | Open Graph and X card tags, see [Social sharing tags](#social-sharing-tags) |
| `product/enabled` | 1 | |
| `product/description_attribute` | `short_description` | `none` switches it off at a scope |
| `product/brand_attribute` | `manufacturer` | printed only when the product has a value |
| `product/gtin_attribute` | empty (none) | |
| `product/mpn_attribute` | empty (none) | `mpn`; printed only when the product has a value |
| `product/model_attribute` | empty (none) | `model` |
| `product/color_attribute` | empty (none) | `color`; a multiselect prints its labels comma separated |
| `product/material_attribute` | empty (none) | `material` |
| `product/offer_mode` | `auto` | `auto`, `always`, `never` |
| `product/price_valid_days` | 365 | 1 to 3650 |
| `product/condition` | `NewCondition` | `UsedCondition`, `RefurbishedCondition`, `DamagedCondition` |
| `product/show_availability` | 1 | |
| `relations/related` | `isRelatedTo` | related products as `isRelatedTo`, `isAccessoryOrSparePartFor` or `none`, see [Product relationships](#product-relationships) |
| `relations/upsell` | `isRelatedTo` | up-sells, same choices |
| `relations/crosssell` | `none` | cross-sells, same choices |
| `product/variants` | 1 | configurables as `ProductGroup`, grouped and bundle items as `isRelatedTo`; 0 prints the parent Product only |
| `product/varies_by` | `color=color,size=size,material=material,pattern=pattern` | configurable attribute code to schema.org property, see [Variants and items](#variants-and-items) |
| `product/shipping_details` | empty (none) | "Shipping details": JSON list of rows, see [Shipping details](#shipping-details) |
| `product/certification_attribute` | empty (none) | see [Certifications](#certifications) |
| `product/certification_issuers` | empty (none) | comma separated issuer names, up to 200 characters |
| `product/width_attribute`, `height_attribute`, `depth_attribute` | empty (none) | see [Dimensions and additional properties](#dimensions-and-additional-properties) |
| `product/width_unit`, `height_unit`, `depth_unit` | `CMT` | `MMT`, `CMT`, `MTR`, `INH`, `FOT` |
| `product/weight_attribute` | empty (none) | |
| `product/weight_unit` | empty (Magento's weight unit: `KGM`, or `LBR` for lbs) | `GRM`, `KGM`, `LBR`, `ONZ` |
| `product/additional_properties` | empty (none) | one `code` or `code:UNIT` per line |
| `reviews/enabled` | 0 | `aggregateRating` and `review` on the Product, see [Reviews](#reviews); also needs Magento's `catalog/review/active` |

`organization/name` exists because `general/store_information/name` (and StoreInfo's name) also names
the store in e-mails: a brand shop that shares its seller's store details (Garnica, sold by De Gouw)
sets the snippet name here and keeps the store name as it is. HTML is stripped from both text settings.

Saving cleans the config cache and invalidates the full page cache.

### Contact points

The "Contact points (Organization)" fieldset holds up to 10 rows of contact type, phone, e-mail, areas
served and languages. Each row becomes one `ContactPoint` in the Organization's `contactPoint`. A single
area or language prints as text, several (comma separated in the admin) as a list.

- Storage: one JSON string at `organization/contact_points`, per scope like every other setting. A
  store view without its own rows inherits the Default Values' rows; removing every row on a scope
  deletes its config row.
- `Model\ContactPoints::clean()` is the only way a value is stored, and `rows()` reads it back through
  the same rules: tags stripped, contact type up to 60 characters, phone `+`, digits, spaces and
  `()./-` up to 30, e-mail validated, list items unique and up to 60 characters. Empty rows, and rows
  without a contact type or without both phone and e-mail, are dropped. The admin row refuses to save
  an incomplete row with a message, so nothing is dropped silently from the form.
- Admin UI: a Nebula Admin snippet (`snippet.nebula_richsnippets_contact_points`,
  `view/adminhtml/templates/snippet/contact-points.phtml`) on the fieldset, because Nebula forms have
  no `dynamic_rows` type. The Alpine component registers as the model `section:organization_contact_points`
  and serializes the rows as one JSON field, so the custom Save controller receives a plain string.

### Product relationships

The Product node lists the products it links to (Catalog > Products > Related Products, Up-Sell
Products, Cross-Sell Products) under the property each link type maps to. `Model\LinkedProducts`
loads them in link position order and keeps only the ones a visitor of the store view can open
(enabled, in the store, visible in the catalog or search). `Model\Schema\ProductLinks` prints
each as a reference, not a full node:

```json
"isRelatedTo": [
  {"@type": "Product", "@id": "https://shop/p.html#product", "name": "Hinge", "url": "https://shop/p.html"}
]
```

The `@id` is the one that product's own page uses, so the graph joins up. At most 10 products per
property (`ProductLinks::MAX_PER_PROPERTY`); two link types on the same property share one list
without duplicates. When the node already has the property (a grouped or bundle product's items),
the links come after those entries, and a product already listed there by url is not repeated.

`isAccessoryOrSparePartFor` reads "this product is an accessory or spare part for the linked
products". Magento's cross-sells usually point the other way (from the machine to its accessories),
which is why they print nothing by default. Map the link type your catalog fills from the accessory's
side. The links are the same for every visitor, so the node stays safe in the full page cache.

To add a property (for example `isSimilarTo`), add it to `Config::RELATION_PROPERTIES` and to the
three select fields in the form JSON. To add a link source, add a type to `LinkedProducts::TYPES` with
its collection in `LinkedProducts::get()`, plus a `relations/<type>` setting.

### Variants and items

With `product/variants` on (the default), `Model\ProductRelations` reads the children from the product's
type instance, which caches them on the product, so the page's own option rendering and the snippet load
them once. Enabled children only, at most 100. The product type modules are optional: `instanceof`
against a class that is not installed is false, so a shop without bundles prints nothing for them.

- **Configurable**: the node becomes a `ProductGroup` with `productGroupID` (the parent SKU),
  `variesBy` and `hasVariant`, one `Product` per variant with its own `@id` (`<url>#variant-<sku>`),
  name, SKU, image (the parent's when the variant has none), GTIN, its option values and an Offer. The
  group itself has no Offer: Google reads the Offers on the variants. A configurable without enabled
  variants stays a plain Product.
- **Only priced variants** go into `hasVariant` (#39). Google's product snippet rules want every Product
  to have an Offer, a review or an aggregateRating, and a variant carries only the Offer, so a variant
  without one is left out. When no variant has an Offer (guest prices hidden in `auto` mode, offer mode
  `never`, or no guest price indexed), the configurable prints as a plain Product with the parent's
  properties and reviews, with no `hasVariant`: a valid product snippet through its review stars. With no
  reviews either, no Product node is printed (#41, see [Price policy](#price-policy-commerce365-b2b)).
- **Variant Offers** follow the same price policy as the parent: guest prices only, read for all variants
  in one query (`GuestPrice::getMany()`), and only while the offer mode allows an Offer. A variant
  without a guest price above zero gets no Offer. Every variant links to the parent page (`url`), since
  NFT has no per-variant URL.
- **`variesBy`**: Google only reads `color`, `size`, `material`, `pattern`, `suggestedAge` and
  `suggestedGender`. `product/varies_by` maps a configurable attribute code to one of them
  (`dikte=size`); a mapped attribute prints as that property on each variant and in `variesBy`, an
  unmapped one as an `additionalProperty` `PropertyValue` with the option's label. The admin field
  keeps only valid pairs (`Model\VariesBy::clean()`), the first pair per attribute wins.
- **Grouped and bundle**: the Product and its Offer stay as they are (the guest index holds the lowest
  item price), and `isRelatedTo` lists the grouped items or bundle selections, each a `Product` with
  name, SKU, image, URL (its own when visible on its own, else the parent's) and a guest price Offer.
- The variant GTIN needs the GTIN attribute loaded on the children: Magento loads the attributes that
  are "Used in Product Listing" on configurable children, so set that on the GTIN attribute.

### Shipping details

The "Shipping details (product offers)" fieldset holds up to 30 rows, one per country: country (ISO
alpha-2), shipping rate, and the handling and transit days, each as a from and to value. Each row becomes
one `OfferShippingDetails` in the Offer's `shippingDetails` (an object for one country, a list for
several). Nothing is printed until a row is saved, and nothing without an Offer.

```json
{
  "@type": "OfferShippingDetails",
  "shippingRate": { "@type": "MonetaryAmount", "value": "175.00", "currency": "EUR" },
  "shippingDestination": { "@type": "DefinedRegion", "addressCountry": "NL" },
  "deliveryTime": {
    "@type": "ShippingDeliveryTime",
    "handlingTime": { "@type": "QuantitativeValue", "minValue": 0, "maxValue": 1, "unitCode": "DAY" },
    "transitTime": { "@type": "QuantitativeValue", "minValue": 1, "maxValue": 2, "unitCode": "DAY" }
  }
}
```

- The rate is one amount per country, in the store's base currency (the currency of the Offer price),
  the same on every product page. It is printed as entered: the module does not read the carriers, so
  enter what the checkout charges, the carrier's handling fee included (Magento adds it on top of the
  table or flat rate). `0` only when the checkout charges nothing. Rates by weight, order value or
  carrier cannot be expressed: state the rate a typical order pays, and keep the full table in
  Merchant Center.
- Days are whole numbers from 0 to 99. Handling is order to hand-over to the carrier, transit is with
  the carrier. Fill in one side and it counts for both; leave both empty and that time is not printed.
  Neither filled in prints no `deliveryTime`.
- Storage: one JSON string at `product/shipping_details`, per scope like every other setting.
  `Model\ShippingDetails::clean()` stores it and `rows()` reads it back through the same rules: country
  upper-cased, rate `0` to `99999.99` with a dot or comma, a reversed day range turned around, the first
  row for a country wins. Rows without a valid country or rate are dropped; the admin form refuses to
  save them, and a second row for the same country, with a message.
- Code: `Model\Schema\OfferShippingDetails` builds the node; `ProductBuilder` adds it to the Offer in
  one line. Admin UI: the snippet `snippet.nebula_richsnippets_shipping_details`, the same Alpine row
  model as the contact points.

Example, De Gouw (website `degouw`, base currency EUR): the table rates are NL/BE 75 and DE/FR 85, and
the table rate carrier adds a fixed handling fee of 100 per order, so the checkout charges, and the rows
state, `NL` and `BE` `175`, `DE` and `FR` `185` (an order of 500). Above the free shipping threshold
(NL/BE 1250, DE 2000) the table rate drops to 0 but the fee stays, so the checkout charges 100 there;
a single rate cannot say that. With a percentage handling fee the rate is the table rate plus that share
of it. Handling and transit days are not in the shop's config; ask the shop. Nothing is configured on
De Gouw by this module.

### Dimensions and additional properties

The Product node can carry `width`, `height`, `depth` and `weight` as `QuantitativeValue`, and a list
of `additionalProperty` as `PropertyValue` (`Model\Schema\ProductMeasures`).

- Each dimension has an attribute and a unit setting. It prints only when the value starts with a
  number above 0: `18`, `18,5`, `38.5000` and an option label like `122cm` all count, `0`, empty and
  text print nothing. The unit is the configured UN/CEFACT common code; values are never converted, so
  pick the unit the attribute is kept in.
- Additional properties are one line per attribute in a textarea, up to 20. `kwaliteit` prints the
  value as text (option labels for select attributes); `dikte_decimal:MMT` prints a number with
  `unitCode`, and skips the property when the value is not a number above 0. The name is the
  attribute's store label. `Model\AdditionalProperties::clean()` drops invalid codes, unknown units and
  repeats on save. Units: `MMT`, `CMT`, `MTR`, `INH`, `FOT`, `GRM`, `KGM`, `LBR`, `ONZ`, `MTK` (m²),
  `MTQ` (m³), `LTR`, `KMQ` (kg/m³), `C62` (piece).
- Nothing is mapped by default, so the Product node only changes once a shop maps its attributes.

De Gouw (sheet materials, Siteation/degouw DGN-42) keeps sheet sizes in centimetres and thickness in
millimetres. Set this on the Default Values; the `cal_*` attributes hold plain numbers on every sheet,
while `lengte`, `breedte` and `dikte` are select attributes with mixed labels (`122`, `122cm`):

| Setting | Value |
| --- | --- |
| Width attribute, unit | `cal_breedte`, Centimetre (CMT) |
| Height attribute, unit | `cal_lengte`, Centimetre (CMT) |
| Depth attribute, unit | `cal_dikte`, Millimetre (MMT) |
| Weight attribute | None: De Gouw's `weight` holds 450 to 700 whatever the thickness, a density (kg/m³) rather than the sheet's weight |
| Additional properties | `dikte_decimal:MMT` and `kwaliteit`, one per line |

A 244 x 122 cm, 18 mm sheet then prints:

```json
"height": {"@type": "QuantitativeValue", "value": 244, "unitCode": "CMT"},
"width": {"@type": "QuantitativeValue", "value": 122, "unitCode": "CMT"},
"depth": {"@type": "QuantitativeValue", "value": 18, "unitCode": "MMT"},
"additionalProperty": [
  {"@type": "PropertyValue", "name": "Dikte", "value": 18, "unitCode": "MMT"},
  {"@type": "PropertyValue", "name": "Kwaliteit", "value": "B/BB"}
]
```

### Return policies

The "Return policies (product offers)" fieldset holds up to 30 rows, one per country: the country
(ISO 3166-1 alpha-2), the policy (`MerchantReturnFiniteReturnWindow`, `MerchantReturnUnlimitedWindow` or
`MerchantReturnNotPermitted`), the days for a finite window (1 to 3650), the return method
(`ReturnByMail`, `ReturnInStore`, `ReturnAtKiosk`, optional) and the return costs (`FreeReturn`,
`ReturnFeesCustomerResponsibility`, optional). Each row becomes one `MerchantReturnPolicy` with
`applicableCountry` in the product Offer's `hasMerchantReturnPolicy`: a single policy prints as an
object, several as a list. No Offer (offer mode, hidden guest prices, no price) means no policies.

- The setting is Organization level (the shop's policy, not per product), stored as one JSON string at
  `organization/return_policies`, per scope like every other setting. A store view without its own rows
  inherits the Default Values' rows; removing every row on a scope deletes its config row.
- `Model\ReturnPolicies::clean()` is the only way a value is stored, and `rows()` reads it back through
  the same rules: country upper-cased and two letters, unknown categories, methods and fees dropped,
  the first row per country wins. A row without a country or policy, or a finite window without valid
  days, is dropped; "no returns" keeps no days, method or fees. The admin row refuses to save an
  incomplete row or a second row for a country, so nothing is dropped silently from the form.
- `ReturnShippingFees` (a fixed return shipping amount) is not offered: it needs a
  `returnShippingFeesAmount` per currency.
- Admin UI: a Nebula Admin snippet (`snippet.nebula_richsnippets_return_policies`,
  `view/adminhtml/templates/snippet/return-policies.phtml`), the same Alpine model pattern as the
  contact points (`section:organization_return_policies`, serialized as one JSON field).
## Locations

The business's physical locations, each printed in the home page Organization's `location` list as a
`LocalBusiness` (or the subtype chosen per location) with its address, phone, e-mail, `geo` and
structured opening hours. The top-level Organization node itself is unchanged; without an active location
for the store view there is no `location` key.

- Admin: **Marketing > Rich Snippet Locations** (`nebula_richsnippets/location/index`; new location
  `nebula_richsnippets/location/new`, edit `nebula_richsnippets/location/edit/location_id/<id>`). A Nebula
  JSON grid (`view/adminhtml/grid/nebula_richsnippets_location_listing.json`: name, city, country, status,
  store views; mass Enable, Disable, Delete) and form (`view/adminhtml/form/nebula_richsnippets_location_form.json`:
  location, address and contact, geo coordinates, opening hours per day). ACL `Nebula_RichSnippets::locations`,
  a child of `Nebula_RichSnippets::config`; menu item `Nebula_RichSnippets::locations`.
- Storage: `nebula_richsnippets_location` (`location_id`, `is_active`, `name`, `business_type`, `street`,
  `postcode`, `city`, `region`, `country_id`, `telephone`, `email`, `latitude`/`longitude` DECIMAL(10,7)
  nullable, `opening_hours` JSON, `sort_order`, `created_at`, `updated_at`) and the store view links in
  `nebula_richsnippets_location_store` (`location_id`, `store_id`; `0` is all store views), both with
  cascading foreign keys. Created by `setup:upgrade` (declarative schema).
- Rules: `Model\LocationData::validate()` runs on save and refuses the whole location, with a message per
  problem, instead of dropping a value; the form opens again with what was typed. `read()` applies the
  same rules to every stored row before it prints. Name, street, city and country (ISO 3166-1 alpha-2) are
  required; phone and e-mail as for contact points; latitude -90 to 90 and longitude -180 to 180, both or
  neither (rounded to 7 decimals); opening hours per day as 24 hour `HH:MM`, closing after opening on the
  same day (no overnight spans), a day with neither time is closed. The form itself refuses a value in the
  wrong format before posting (times, phone, e-mail, coordinate ranges); the rules that span two fields
  (closing after opening, both coordinates) are refused by the save with a message.
- Opening hours: days with identical hours share one `OpeningHoursSpecification` whose `dayOfWeek` lists
  them (`https://schema.org/Monday`, ...); a single day prints as text. Closed days are left out.
- `@id` is the store's base URL plus `#location-<location_id>`. `geo` only prints when both coordinates are
  set. Business type: empty is `LocalBusiness`, else `HardwareStore`, `WholesaleStore` or `Store`.
- Full page cache: `Model\Location` is an `IdentityInterface` with the cache tag `nebula_rs_loc`, and the
  home page block is `Block\JsonLd`, whose identities (from `OrganizationBuilder::getIdentities()`) put
  that tag on the cached page. Saving, deleting, enabling or disabling a location (also by mass action)
  purges the cached home page, built in cache and Varnish alike, without a manual flush.
- The seam: `Api\LocationsInterface::getLocations()` returns the cleaned locations of the current store view.
  The default, `Model\Locations\DbLocations`, reads the active rows linked to the store view or to all store
  views, by `sort_order` then name. A store locator (a later Nebula Pro module, a shop) can add a
  `preference` for the interface in its `etc/di.xml`; it must clean the `nebula_rs_loc` tag when its data
  changes. The column names follow Magento's inventory source (`street`, `postcode`, `city`, `region`,
  `country_id`, `latitude`, `longitude`), so a locator built on those can map one to one.

```json
"location": [
  {
    "@type": "HardwareStore",
    "@id": "https://www.example.nl/#location-1",
    "name": "De Gouw Utrecht",
    "address": {
      "@type": "PostalAddress",
      "streetAddress": "Industrieweg 1",
      "postalCode": "3542 AD",
      "addressLocality": "Utrecht",
      "addressCountry": "NL"
    },
    "telephone": "+31 30 123 45 67",
    "openingHoursSpecification": [
      {
        "@type": "OpeningHoursSpecification",
        "dayOfWeek": ["https://schema.org/Monday", "https://schema.org/Tuesday", "https://schema.org/Wednesday",
          "https://schema.org/Thursday", "https://schema.org/Friday"],
        "opens": "08:00",
        "closes": "17:00"
      },
      { "@type": "OpeningHoursSpecification", "dayOfWeek": "https://schema.org/Saturday", "opens": "09:00", "closes": "12:00" }
    ],
    "geo": { "@type": "GeoCoordinates", "latitude": 52.0907374, "longitude": 5.1214201 }
  }
]
```

## Adding a schema type

1. Implement `Nebula\RichSnippets\Model\Schema\SchemaBuilderInterface::build()`: return the node with
   its `@type` (the view model adds `@context`), or `null` to print nothing. Use only data that is the
   same for every visitor; the page is cached for guests and customers alike.
2. Register it in `etc/di.xml` on `Nebula\RichSnippets\ViewModel\JsonLd`'s `builders` argument
   under a new code.
3. Name the code in the `schemas` argument of the page's block. For a page this module does not cover
   yet, add a layout file with a new block in `before.body.end` and add that block to `keptBlocks`, or
   NFT drops it.
4. Add a config switch (`etc/config.xml`, `Model\Config`, `Model\ScopedSettings` and the form JSON) if
   the type should be switchable.

Encoding uses `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG`, so no value can close
the script element.

## Testing

- Unit: from a Magento root that has this package, `vendor/bin/phpunit -c dev/tests/unit/phpunit.xml.dist <package>/code/Nebula/RichSnippets/Test/Unit`
  (encoding and script safety, breadcrumb positions, product image order and filters, settings cleaning, store details, path migration,
  social tags, location rules, the locations source and the Organization's `location` output,
  dimensions and additional properties with the De Gouw mapping, shipping details, ProductGroup and related items, product relationship mapping, review and rating nodes). The review tests mock Magento's generated collection factories, so run them
  with Magento's unit bootstrap (the `phpunit.xml.dist` above), which generates factories on the fly.
- Gates: `composer install --working-dir=dev-tools`, then `dev-tools/vendor/bin/phpcs` and
  `dev-tools/vendor/bin/nebula-gates` (also in `.github/workflows/ci.yml`).
- Storefront: `tests/playwright/rich-snippets.spec.ts`. Copy it into
  `nebula-src/Nebula-Admin/tests/playwright/specs/` and run it there with `--workers=1`. As a guest it
  fetches the home page, a category and a product, parses every ld+json script, checks the types, one
  Product, sequential breadcrumb positions, no Offer while guest prices are hidden, and no `require.js`.
  On those pages and a CMS page it checks that every `og:`/`twitter:` tag prints once and that no
  `twitter:title`, `twitter:description` or `twitter:image` is printed.
  It also opens the settings form; `RICH_SNIPPETS_ADMIN_WRITE=1` adds a save round trip on store view 1.
  It also opens the settings form and the locations grid and form; `RICH_SNIPPETS_ADMIN_WRITE=1` adds a
  save round trip on store view 1 and a location that must reach the cached home page and leave it again.
- By hand: `curl -s https://<shop>/ | grep -c require.js` (0), and paste a page's HTML as code into
  Google's Rich Results Test (a `.test` host is not reachable for it).

## Migrating from Siteation_RichSnippets

Same output, new names. `Setup\Patch\Data\MigrateSiteationRichSnippets` runs once on `setup:upgrade`:

- copies every `siteation_richsnippets/*` row in `core_config_data` to `nebula_richsnippets/*` at the
  same scope (a row already under the new path wins);
- gives every admin role that had `Siteation_RichSnippets::config` the new `Nebula_RichSnippets::config`.

The old rows stay, so the old module still finds its settings if you switch back. Then disable the old one:

```bash
bin/magento module:disable Siteation_RichSnippets
bin/magento module:enable Nebula_RichSnippets
bin/magento setup:upgrade
```

Renamed: admin route `siteation_richsnippets/settings/edit` to `nebula_richsnippets/settings/edit`, menu
item `Nebula_RichSnippets::settings`, form `nebula_richsnippets.json`, data provider
`nebula_richsnippets.form`, option source `nebula.richsnippets.product_attribute`, layout blocks
`nebula.richsnippets.home|category|product`. Scripts that write the settings must use the new paths.
The old `Siteation\StoreInfo` view models are replaced by `Api\StoreDetailsInterface`, which reads the
same config paths.

## License
Proprietary, see `LICENSE`.
