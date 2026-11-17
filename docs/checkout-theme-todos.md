# Checkout theme(s) — TODO / roadmap

Feature + polish backlog for the standalone checkout skins (`default`, `fylgja`, and the commercial
`shopify` add-on). Captured 2026-07-16 from user direction. Newest/most-actionable first; tick when shipped.
These are UX/chrome features for the checkout experience — separate from the payment-surface work in
[`5b-payment-surfaces.md`](5b-payment-surfaces.md).

## Chrome / distraction-free checkout

- [x] **A checkout must NEVER render the storefront header or footer.** They distract from the buying
      process. ~~Today the **non-focused skins (`default`, `fylgja`) still render the site header + footer**;
      only the "focused" skins (e.g. `shopify`) hide them.~~ **Done 2026-07-16:** header/footer suppression
      is now the default for **all** checkout skins — `Observer\FocusedCheckoutShell` strips
      `header.container`/`footer-container`/`page.top` unconditionally on the checkout handle (no longer
      gated on the per-skin `focused` flag, and no longer needs `SkinPool`/`Config`). The checkout owns its
      own minimal chrome (logo + back link + summary), nothing else.
      - **Bug this exposes (found 2026-07-16):** on the `default`/`fylgja` skins the rendered storefront
        header carries Alpine components (`nftNavigation`, `nftMinicart`, `nftTheme`, `nftCustomer`,
        `nftWishlist`, `nftCompare`, `nftSearch`, `nftMessages`) but the checkout page does **not** load the
        theme JS bundle that registers them, so `@alpinejs/csp` throws ~52 "Undefined variable" pageerrors
        per checkout load. Removing header/footer from checkout fixes both the UX and these errors in one go.

- [x] **Configurable webshop logo in the checkout header.** **Done 2026-07-16:** the checkout renders its
      own top bar (`.c-topbar` in `onepage.phtml`) with a store logo. Config `nebula_checkout/general/logo`
      (image upload → `pub/media/siteation/checkout/`) with a fallback chain: checkout logo → theme logo
      (`design/header/logo_src`) → store-name text. Skin-agnostic (`.c-topbar__*` classes + `--checkout-*`
      tokens, incl. `--checkout-logo-height`). Resolution: `Block\Checkout::getLogoUrl()`/`getLogoAlt()`.

- [x] **Back-to-shop button/link.** **Done 2026-07-16:** a "Continue shopping" link in the same `.c-topbar`,
      returning to the storefront home. Toggle `nebula_checkout/general/show_back_link` (default on);
      `Block\Checkout::isBackLinkEnabled()`/`getShopUrl()`.

## Content / merchandising

- [~] **Marketing content container(s)/blocks.** **Phase 1 done 2026-07-16:** four skin-agnostic zones
      (`checkout.banner`/`checkout.trust`/`checkout.aside.extra`/`checkout.footer`) wired via `getChildHtml()`
      in `onepage.phtml`, each with a config-driven **CMS slot** (`nebula_checkout/marketing/*_cms_block`,
      `ViewModel\Marketing`) + base `.c-mkt-*` styling. Verified rendering on default+fylgja, 0 pageerrors.
      **Phase 2 done:** `magento2-checkout-storeinfo` bridge — payment/trust badges (Z3) + USP strip (Z4)
      from the StoreInfo modules + agnostic `magento2-icons-payment`. **Phase 3 done:** built-in guarantee +
      testimonial blocks (Z2, config-driven). **Phase 4 done:** `MarketingStylePool` + selectable
      `minimal`/`badges`/`cards` presets (`badges`/`cards` ship in the Shopify skin, skin-independent).
      **Task 4 feature-complete** (optional follow-ups: core `icon\|label` USP fallback for the no-bridge case;
      NFT-storefront compat for the StoreInfo modules). See [`checkout-marketing-blocks-plan.md`](checkout-marketing-blocks-plan.md).

- [x] **Configurable merchant notification banner.** **Done 2026-07-16:** `Block\Marketing\Banner` →
      the `checkout.banner` (Z1) zone. Admin-configurable text + type (info/warning/success) + optional
      show-from/show-until date window (store timezone). Config
      `nebula_checkout/marketing/{show_banner,banner_text,banner_type,banner_from,banner_to}`; opt-in,
      self-guarding (hidden when disabled/empty/out-of-window). `.c-notice` styling in the core skin.
      Verified default+fylgja, scheduling honored, 0 pageerrors.

## Success page

- [x] **A classy order success page.** **Done 2026-07-16:** the checkout module owns the success page —
      `Block\Success` + `success/native.phtml` render a designed overview (items, totals, delivery, order #,
      email) in the checkout's `.c-*`/token style. Config `nebula_checkout/success/active` toggles native
      (default) vs the theme's default page. Module layout excluded from the reset via `di.xml`; the theme's
      `checkout_onepage_success.xml` override was removed (template kept for theme-mode). Verified E2E on both
      modes with real orders, 0 pageerrors.
      - **Order status timeline — Done 2026-07-16:** generic + extensible `Block\Success\Timeline` driven by
        the Magento order state/status (placed → processing → shipped → delivered), shows native shipment
        tracks. Extension seams for carrier modules (PostNL/Sendcloud): merge statuses/steps into
        `Model\Timeline\StepPool` (di.xml) + inject per-step tracking UI via `checkout.success.timeline.<code>`
        containers. Toggle `nebula_checkout/success/show_timeline`. Verified: resolver across all states,
        E2E render, real shipped order shows "Shipped" current + track. See README "Extending the timeline".
