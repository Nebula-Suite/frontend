# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack.

## [Unreleased]

### Fixed

- **The checkout logo carries width and height**, read from the logo file.
- The payment step shows the terms and conditions of the store view. Stores with a required agreement
  could not take orders, because the page had no box to tick and Magento refused the order.
- A long unbroken text next to a checkbox or radio button, such as a bare link, wraps. It no longer
  widens the page on a phone or shrinks the box.

## [1.3.0] - 2026-12-13

### Fixed

- The config section migration no longer overwrites a value already stored under the new path.

## [1.2.0]

No changes in this package. The version moves in lockstep with the stack.

## [1.0.0]

First release. A standalone, theme-agnostic native Alpine checkout for Magento 2: a single-page flow
(Delivery → Payment) over Magento's own service contracts, through same-origin JSON controllers.

**It has zero `siteation/*` dependencies.** It requires only Magento, installs on any theme, NFT, stock,
Luma-family, or a third-party Hyvä theme, and a CI job enforces that mechanically by installing the package
alone, with no path repositories and no sibling packages present.


### Added

- **Per line hook in the order summary.** The blocks of the new
  `checkout.summary.item.extra` container render once per summary line, under the product name, with the
  quote item set as `item`. Empty by default; Nebula Pro product labels use it.
- **The checkout.** A block, `nft/checkout/*` JSON controllers (estimate shipping, shipping information,
  payment information and place order, coupon) built on Magento's checkout service contracts, redirect
  resolvers, and reCAPTCHA v3 validation on place-order.
- **Self-contained frontend.** Its own `@alpinejs/csp` bootstrap and a **prebuilt** `checkout.js` (built
  in-module with esbuild and committed), so installing needs no theme Node build. A framework-free boot
  watchdog shows a reload fallback if the bundle never initialises.
- **A CSS-framework-agnostic skin model.** Semantic `.c-*` classes over a `--checkout-*` token contract;
  `tokens.css` and the structural `checkout.css` always load, and a skin is a thin override layered on top.
  Ships `default` and an alternate **Fylgja** skin (pill buttons, softer shapes, oklch hue/chroma re-theming
  knobs), swapping skins changes the look with zero markup change. Built with cssnano; no Tailwind, no
  Lightning CSS.
- **Backend skin selector.** A `Checkout Skin` dropdown (`nebula_checkout/general/skin`) listing every
  skin registered in `SkinPool` via `di.xml`. The selected skin's CSS loads through `pageConfig`, which is
  immune to the base-layout reset. Installing a skin add-on makes it appear automatically, no CLI, no
  template or layout override.
- **Checkout-owned top bar.** With the storefront header gone, the checkout renders its own minimal bar: a
  store logo linking home (configurable, falling back to the theme logo then the store name) and a
  "Continue shopping" link (`nebula_checkout/general/show_back_link`).
- **Order-success page.** `Block\Success` and `success/native.phtml` render a designed overview, items,
  totals, delivery method, order number, email, in the checkout's own classes and active skin. Set
  `nebula_checkout/success/active` to **No** to delegate back to the store theme's default success page.
- **Order-status timeline** on the success page (Order placed → Processing → Shipped → Delivered), driven by
  Magento order state and status and showing native shipment tracks. Two extension seams for carrier and
  tracking modules: merge statuses or new steps into `Model\Timeline\StepPool` through `di.xml`, or inject
  per-step UI into the `checkout.success.timeline.<code>` layout containers.
- **Marketing zones**: four skin-agnostic layout containers for merchant content: `checkout.banner` (under
  the top bar), `checkout.trust` (above the pay button), `checkout.aside.extra` (below the order summary)
  and `checkout.footer`. Each stacks any layout-injected blocks plus a store-configured **CMS block slot**.
  An empty zone renders nothing at all, no stray wrapper.
- **Built-in marketing blocks**, all opt-in and self-guarding (they render nothing without content):
  - a **merchant notification banner** with type (info / warning / success) and an optional show-between
    date window in store timezone;
  - a **free-shipping progress bar** ("€X away from free shipping") computed from the quote subtotal
    against a configured threshold;
  - **guarantee** and **testimonial** panels in the order-summary aside;
  - a **USP strip** for the footer, so USPs work *without* the optional StoreInfo bridge. When the bridge is
    installed it removes this block and renders the merchant's StoreInfo USPs instead, so the two never
    appear together.
- **Selectable marketing style presets.** A `MarketingStylePool` (mirroring `SkinPool`) and a
  `Marketing Style` dropdown. The core registers `minimal`; skin add-ons register richer presets. The
  checkout root receives a `c-mkt-style--<code>` class that preset CSS targets, so a preset is chosen
  **independently of the skin**, the default skin with the `cards` preset is a valid combination.
- **Extension points** so add-ons can inject UI without a template override: `checkout.express` (above the
  email field), `checkout.payment.extra` and `checkout.summary.extra`, plus
  `Api/V1/CheckoutRedirectResolverInterface`, the public seam for payment providers that need a dynamic
  post-order redirect target. A Mollie resolver ships built in and suppresses itself when Mollie is absent.
- **Per-store rollout toggle** (`nebula_checkout/general/active`), falling back to the stock checkout
  when off, plus `Plugin/DisableKnockoutCheckout` and a self-contained layout that strips the stock
  KnockoutJS checkout.
- **Accessibility**: fieldset/legend radio groups, `aria-current` on the active step, a named complementary
  landmark, labelled inputs, `role="alert"` errors and a visible `:focus-visible` ring.
- A data patch migrating the gateway-redirect map from `nebula_nft/checkout/*` to
  `nebula_checkout/payment/*`.
- Repository hygiene files (README, CHANGELOG, `.editorconfig`, `.gitignore`, LICENSE, SECURITY.md).

### Changed

- **BREAKING: checkout marketing moved to nebula/magento2-checkout-marketing.** The notification banner, free-shipping bar, guarantee, testimonial and USP strip blocks, `ViewModel\Marketing`, `Model\Config\Source\NoticeType`, their templates, their CSS and every Marketing setting except Marketing Style now ship with the new package, in the `Nebula\CheckoutMarketing` namespace. The four zone containers stay and render empty without it; `onepage.phtml` renders a zone's CMS slot only when a `marketing` view model is set. `MarketingStylePool`, `Config::getMarketingStyle()` and `Config::getMarketingCmsBlock()` stay. Config paths are unchanged, so stored values carry over.
- **The `nebula/magento2-nft-core` dependency was removed.** The module now ships its own trimmed
  `Price`, `ProductImage`, `Directory` and `ReCaptcha` view models and declares its own route, so it depends
  on Magento alone. This is what makes it installable on any theme.
- **The flow is a one-page progressive-disclosure accordion**, replacing the numbered stepper. The Delivery
  step (contact, address, method) collapses to a checked summary with an Edit affordance once complete, and
  Payment reveals below it; focus moves to the active step's heading. Also adopted: an express-pay slot
  above the email field, a collapsed order summary on mobile that taps to expand (always open on desktop),
  and `type="tel"` / `inputmode="tel"` phone fields. Postcode stays a text field, unlike a US-only numeric
  ZIP, it has to accept international formats.

### Fixed

- **The checkout summary listed no item options.** Each line now shows what was chosen (variant,
  custom options, bundle choices, downloadable links), from core's configuration helper for the
  item's type, as the cart does.
- **The success page summary had a hole above the totals.** The totals kept the checkout
  summary's divider spacing, and on NFT that divider is the colour of the panel, so a blank band
  sat between the last item and Subtotal. On the success page the totals now follow the items at
  row spacing. The checkout summary is unchanged.
- **The checkout summary had blank bands above the first item and above Subtotal.** The
  hidden summary title kept the items' top margin, and the totals kept a divider and spacing that, on
  NFT, is the colour of the panel, so only a gap of about 45px showed. The items now start at the
  top of the summary and the totals follow them at row spacing, as on the success page.
- **A guest could not create an account from the success page.** The native success page
  replaced core's success block, and a reset theme such as NFT drops core's Knockout registration
  block with it. A server-rendered offer now shows the order email and a Create an Account button,
  with core's own gating (logged in, registration off, email taken, invalid address all hide it).
  A theme that keeps core's block renders that one instead, so the offer never shows twice.
- **A region survived a country change.** Core merges each posted address into the
  quote's existing one key by key, and the checkout only set a region when one was given. So an
  address saved as US / Michigan and then changed to a country without regions kept Michigan.
  Shipping, a separate billing address, billing copied from shipping, and a virtual quote's
  billing step now always set the region and its id, empty when there is none.
- **A US order could not be placed: "regionId is required".** The address forms offered
  State / Province only as optional free text, for every country, and posted no region id.
  A country with a region list now gets a select, required where the store requires a region
  (`general/region/state_required`), and the chosen id is posted for shipping, a separate
  billing address and a virtual quote's billing step. A saved address prefills its region id.
  Countries without a list keep free text, required when the store says so.
- **A typed option value holding angle brackets showed empty in the checkout summary.** A text
  option typed as `<b>` arrives raw in core's plain `print_value`, and stripping tags from it
  removed the whole value. The plain value now only has its entities decoded; only the formatted
  value is stripped.
- **The success page listed no item options.** Each order line now shows what was chosen, read from
  the order item's stored options (variant, bundle choices with qty and price, custom options, and
  the purchased downloadable link titles), in the same order as the checkout summary. The package
  now requires `magento/module-downloadable` for those titles.
- **The focused shell is unconditional.** The checkout strips the site header and footer for *every* skin,
  not only those flagged `focused`. The `default` and `fylgja` skins previously rendered the storefront
  header, whose Alpine components are not registered on checkout, roughly 52 "Undefined variable" page
  errors per load. The per-skin `focused` flag is now reserved for optional focused-only extras.
- **The order summary showed the parent (grey) image for a selected configurable variant.** The template
  rendered the quote item's product directly, bypassing Magento's item resolver and therefore the
  `checkout/cart/configurable_product_image` setting entirely, so no configuration change could fix it.
  `ViewModel\ProductImage::itemUrl()` now prefers the `simple_product` option child.
- **A cart holding only virtual or downloadable products could not check out.** Such a cart has no
  shipping rates, and Continue waited for one. Now, as in Luma, it skips delivery: the first step
  (Contact & billing) takes an email and a billing address through a new `nft/checkout/billingInformation`
  controller, then payment follows. The summary, the success page and its timeline show no shipping, and
  a signed-in customer's form prefills from the default billing address.

### Suggests

`magento/module-re-captcha-ui` (reCAPTCHA v3 on place-order, resolved at runtime),
`mollie/magento2` (the built-in post-order redirect resolver), and
`nebula/magento2-layout-strip` (only on layout strip themes such as NFT).

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
