# Nebula_Checkout
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

A **standalone, theme-agnostic** native Alpine checkout for Magento 2, extracted from the Nebula Storefront
stack. Single-page checkout (Shipping → Payment) over Magento **service contracts** via same-origin JSON
controllers, `form_key` + checkout session, quote read server-side, reCAPTCHA-capable. The UI is
**CSS-framework-agnostic**: semantic classes + design tokens, with a hand-authored default skin or a Fylgja
skin (scaffold, work in progress).

> Status: **fully decoupled + rollout-ready (steps 2 to 6 done)**. All checkout-specific PHP, the admin config
> (migrated to `nebula_checkout/payment/*` via a data patch), the self-contained layout + `onepage.phtml`,
> the prebuilt **JS bundle** (own `@alpinejs/csp` bootstrap), and the **CSS skin** now live here. The template
> carries only semantic `.c-*` classes against the `--checkout-*` token contract, **no Tailwind, no theme
> build required**. Default skin = hand-authored modern CSS (cssnano-minified, no Lightning CSS);
> `checkout.fylgja.css` is the co-maintained Fylgja alternate (drop-in). A **per-store rollout toggle**
> (`nebula_checkout/general/active`) gates the takeover, and a **framework-free watchdog** shows a reload
> fallback if the bundle never boots. Remaining: step 7 (theme keeps only token overrides) + housekeeping.

See the full rationale in `docs/checkout-comparison/` (repo root) and the plan at
`~/.agent/plans/swirling-sniffing-brooks.md`.

---

## Why a separate module

The checkout today is split: backend in `nebula/magento2-storefront-core`, UI (templates, TS, esbuild entry,
Tailwind classes, layout override) inside `nebula/magento2-theme-storefront`. That couples the whole
feature to the theme. This module reunites the feature and makes it installable on any theme.

## Design decisions (baked into the scaffold)

| Decision | Choice | Why |
|---|---|---|
| Module name / namespace | `Nebula_Checkout` / `Nebula\Checkout\` |, |
| Composer package | `nebula/magento2-checkout` | sits beside the other `siteation/magento2-*` packages |
| Route | **joins** the existing `nft` route, keeps `nft/checkout/*` paths | the compiled Alpine bundle hardcodes those endpoints; no breakage during extraction |
| View models | the module ships its **own** `Price`, `ProductImage`, `Directory`, `ReCaptcha` (`ViewModel/`) | zero Siteation dependency, installs on any theme with just Magento (they were briefly reused from storefront-core; now owned, trimmed to what checkout needs) |
| reCAPTCHA / Mollie / layout strip | runtime-guarded, **not** required/sequenced | module installs cleanly without them; the layout strip opt-outs are strings in `di.xml` (checkout page in storefront-core, success page here), inert where the strip is absent |
| Frontend build | **module owns it** (own esbuild), ship prebuilt `checkout.js` | drop-in install with no theme Node build |
| Styling | semantic classes + `tokens.css`, swappable skin | remove hard Tailwind lock-in; Fylgja-ready |

> **Fully standalone:** the module has **no Siteation dependency**, it requires only Magento modules and
> ships its own view models, JS bundle, and CSS skin. It installs on any theme (Nebula Storefront, stock, Luma-family, a
> foreign Hyvä theme). The four view models were briefly reused from `storefront-core` during extraction; they are
> now owned here (trimmed to the checkout's needs) so the repo is self-contained and distributable.

---

## Port map: what moves here, from where

### PHP: MOVE from `storefront-core` (checkout-specific, already theme-independent → low risk)

| Source (`magento2-storefront-core/`) | Destination (`Nebula\Checkout\`) |
|---|---|
| `Block/Checkout.php` | `Block/Checkout.php` |
| `Controller/Checkout/EstimateShipping.php` | `Controller/Checkout/EstimateShipping.php` |
| `Controller/Checkout/ShippingInformation.php` | `Controller/Checkout/ShippingInformation.php` |
| `Controller/Checkout/PaymentInformation.php` | `Controller/Checkout/PaymentInformation.php` |
| `Controller/Checkout/Coupon.php` | `Controller/Checkout/Coupon.php` |
| `Model/Checkout/ReCaptchaValidator.php` | `Model/Checkout/ReCaptchaValidator.php` |
| `Model/Checkout/MollieRedirectResolver.php` | `Model/Checkout/MollieRedirectResolver.php` |
| `Api/V1/CheckoutRedirectResolverInterface.php` | `Api/V1/CheckoutRedirectResolverInterface.php` |

On move: change namespace `Nebula\StorefrontCore\` → `Nebula\Checkout\` for these classes.

### View models: OWNED (follow-up: dropped the storefront-core dep)
`ViewModel/{Price,ProductImage,Directory,ReCaptcha}.php`, the module ships its own (trimmed) copies, so it
has no `storefront-core` dependency. storefront-core keeps its own broader versions for the ~10 other surfaces that use
them; the two are independent.

### Config: MOVE / SPLIT

| Item | Action |
|---|---|
| `etc/frontend/di.xml` → `PaymentInformation` `redirectResolvers` (mollie) | move to this module's `etc/frontend/di.xml` (re-point to `Nebula\Checkout\...`) |
| `etc/frontend/di.xml` → `HeaderManager` speculation-rules | **stays** in storefront-core (not checkout) |
| `etc/adminhtml/system.xml` → `nebula_storefront/checkout/gateway_redirect_map` | move the checkout field group here (keep config path or migrate, see below) |
| `etc/acl.xml`, `etc/csp_whitelist.xml`, `etc/config.xml` CSP | checkout needs **nothing** moved, CSP posture is site-wide and inherited; the checkout is already inline-script-free |
| `etc/frontend/routes.xml` (`nft/cart/giftMessage`) | **stays** in storefront-core; this module joins the `nft` route (done) |

> `gateway_redirect_map` config-path: keep `nebula_storefront/checkout/gateway_redirect_map` for a zero-migration
> move, or switch to `nebula_checkout/general/gateway_redirect_map` with a data patch. Decide at move time.

### Frontend: MOVE from the theme
| Source (`magento2-theme-storefront/`) | Destination |
|---|---|
| `Magento_Checkout/layout/checkout_index_index.xml` | `view/frontend/layout/checkout_index_index.xml` (+ strip KO itself; drop layout strip assumption) |
| `Magento_Checkout/templates/onepage.phtml` | `view/frontend/templates/onepage.phtml` (rewrite to semantic classes) |
| `web/ts/components/checkout.ts` + `ts/checkout.ts` | `view/frontend/web/js/src/` (own Alpine bootstrap) |
| `web/ts/util/config.ts`, `web/ts/recaptcha.ts` | copy into `web/js/src/` (in-bundle) |
| Tailwind classes in the template | replaced by the semantic-class + `tokens.css` contract |

The block-injecting layout will reference `Nebula\Checkout\Block\Checkout` and keep injecting the
shared storefront-core view models.

---

## Remaining steps (from the plan)

1. **[done]** module skeleton, route, tree, token contract.
2. **[done]** Moved the checkout PHP (table above); namespaces + storefront-core references updated; added this
   module's `etc/frontend/di.xml` (redirect resolvers), `etc/adminhtml/system.xml` (config path
   `nebula_checkout/payment/gateway_redirect_map`), `etc/acl.xml`, and a data patch migrating the old
   `nebula_nft/checkout/*` value. Old copies removed from storefront-core; theme layout/template repointed.
   Verified: DI graph resolves in the frontend area (incl. injected Mollie resolver), data patch recorded,
   `/checkout` 302s to cart, `/nft/checkout/*` route resolves.
3. **[done]** Moved `checkout_index_index.xml` + `onepage.phtml` into the module. The layout is
   theme-agnostic: `<referenceBlock name="checkout.root" remove="true"/>` strips the stock KO checkout on
   any theme, the native block is renamed `checkout.native` (no collision), and `etc/di.xml` opts the file
   out of the layout strip (else the strip would delete our block on Nebula Storefront). Theme copies removed.
   Verified in a real browser (add-to-cart → `/checkout` 200): native `x-data="nftCheckout"` renders, step
   indicator present, `dist/nft-checkout.js` loads, **no KO leak** (`checkoutProvider` absent), Alpine
   mounts with no JS errors.
4. **[done]** Ported the JS into `view/frontend/web/js/` with its own **Alpine bootstrap** (reuses a host
   `window.Alpine`, else self-boots `@alpinejs/csp`, drop-in on any theme), in-bundle `config`/`recaptcha`
   utils, and an in-module esbuild build; committed the prebuilt `checkout.js`. The template now loads
   `Nebula_Checkout::js/checkout.js`. The theme's dead checkout TS was removed and its cart gift-count
   split into `dist/nft-cart.js`. Verified in a real browser: module bundle loads (old `dist/nft-checkout.js`
   gone), component mounts, `estimateShipping` fires (HTTP 200, rate rendered reactively), no JS errors.
5. **[done]** Rewrote `onepage.phtml` to **semantic `.c-*` classes** against the `--checkout-*` token
   contract (`web/css/src/tokens.css`), zero Tailwind utilities in markup. Shipped the **default skin**
   (`web/css/src/checkout.css`, hand-authored modern CSS: custom props, color-mix, `:focus-visible`;
   layered: tokens in `theme`, rules in `components`). Build =
   **cssnano** minify + modern browserslist, **no transpile / not Lightning CSS** → committed
   `web/css/{tokens,checkout}.css`, added to the checkout `<head>` by the layout. Scaffolded the
   **Fylgja** skin (`checkout.fylgja.css`, co-maintained). A11y: fieldset/legend radio groups, `aria-current`
   step, named complementary landmark, labelled inputs, visible focus ring. Verified in a real browser:
   checkout subtree is 100% semantic (no Tailwind), styled correctly, order flow works (estimate → shipping
   → payment), CSP clean, no JS errors.
6. **[done]** Per-store rollout toggle `nebula_checkout/general/active` (system.xml + config.xml default on
   + `Model\Config`): native block gated by `ifconfig`; when off, `Plugin\DisableKnockoutCheckout` restores the
   stock KO checkout (no-op on Nebula Storefront). Framework-free `web/js/watchdog.js` reveals a reload fallback (+ hides the
   inert form) if `window.__nftCheckoutBooted` is unset after 8s. Verified: normal boot / killed bundle /
   toggle-off all behave.
7. Theme keeps only token overrides. (The theme layout/template were already removed in step 3; storefront-core no
   longer references checkout. Any residual theme-token defaults stay in the theme.)

## Verify (per step)
- After step 2: the four `nft/checkout/*` endpoints return byte-identical JSON to today.
- After step 5: swap default skin ↔ Fylgja skin with **zero** `.phtml` changes; checkout still works.
- End-to-end: guest + logged-in (NL) order placement on **Nebula Storefront and a stock/Luma theme**, coupon
  apply/remove, reCAPTCHA v3 enforced, CSP enforce with no violations, and `composer require` with **no**
  `npm build` yields a working checkout.

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Siteation. See [LICENSE](LICENSE).

## Source

This repository is a read only mirror, generated from [`packages/magento2-checkout`](https://github.com/Nebula-Suite/nebula-storefront/tree/main/packages/magento2-checkout). Open changes and issues there.
