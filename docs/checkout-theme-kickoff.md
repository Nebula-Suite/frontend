# Checkout-theme work — session kickoff brief

Start-here orientation for a fresh session picking up the checkout-theme UX backlog
([`checkout-theme-todos.md`](checkout-theme-todos.md)). Captured 2026-07-16.

## Where you are
`Nebula_Checkout` (`package-source/nebula/magento2-checkout`, repo `Siteation/magento2-checkout`,
branch **`feat/checkout-standalone-accordion`**) is a **standalone, theme-agnostic** single-page Alpine
checkout. UI = semantic `.c-*` classes against a `--checkout-*` token contract, no Tailwind/theme build.
Read `README.md` first, then `docs/5b-payment-surfaces.md`. Skins: `default` (hand-authored CSS), `fylgja`
(co-maintained), and the commercial `shopify` add-on. Active skin config path: `nebula_checkout/general/skin`.

**Test env:** Magento 2.4.9, PHP 8.4, Valet, `https://shop.test` (self-signed). Verify in-browser with
cached Chromium (Playwright browser mismatch — point `executablePath` at the cached CfT binary; see the
variant-image session for the exact one-liner). Dev mode → `cache:flush config full_page block_html` after
config/layout/template edits; no static deploy. **NEVER** `s:s:d -f`.

## The map (key files)
- **Layout:** `view/frontend/layout/checkout_index_index.xml` — the whole checkout page; wires the
  `ProductImage` ViewModel, block `Nebula\Checkout\Block\Checkout`, template `onepage.phtml`.
- **Template:** `view/frontend/templates/onepage.phtml` — the entire checkout (form + summary). This is where
  a checkout-owned top bar (logo + back link), marketing slots, and the notification banner would render.
- **Chrome stripping:** `Observer/FocusedCheckoutShell.php` — on `layout_generate_blocks_after`, `unsetElement`s
  `header.container` / `footer-container` / `page.top` **only when the active skin's manifest has `focused: true`**.
- **Skins:** `Model/SkinPool.php` (manifest incl. the `focused` flag) + `Model/Config/Source/Skin.php` +
  `Model/Config.php`. Skin CSS lives under `view/frontend/web/`.
- **Config:** `etc/adminhtml/system.xml` (group `nebula_checkout`), `etc/config.xml` (defaults, incl.
  `<skin>default</skin>`). Add new admin fields (logo, notification text/toggle) here.
- **Success page:** the onepage-success template is currently the **theme's**
  `magento2-theme-frontend-nft/Magento_Checkout/templates/success.phtml` + layout
  `Magento_Checkout/layout/checkout_onepage_success.xml` — decide whether the redesigned success page moves
  into this module (recommended, to keep the checkout self-contained) or stays in the theme.

## Suggested order (do ONE per session, verify both skins, restore config)

1. **No storefront header/footer on checkout (start here — it's also a live bug).**
   Today `default`/`fylgja` are **not** `focused`, so they render the site header — whose Alpine components
   (`nftMinicart`, `nftNavigation`, `nftTheme`, `nftCustomer`, `nftWishlist`, `nftCompare`, `nftSearch`,
   `nftMessages`) aren't registered on the checkout page → **~52 `@alpinejs/csp` "Undefined variable"
   pageerrors per load** (reproduce: set `nebula_checkout/general/skin=default`, load `/checkout` with an
   item, watch pageerrors). **Fix:** make chrome-stripping unconditional — either drop the `focused` gate in
   `FocusedCheckoutShell` (strip for *all* checkout skins) or set `focused: true` on every skin manifest.
   Prefer the former: the checkout owns its own minimal chrome; `focused` then only toggles optional extras,
   not the header/footer. Verify: 0 pageerrors on `/checkout`, no header/footer, on default + fylgja.
   *(This unblocks #2/#3 — the checkout needs its own top bar once the site header is gone.)*

2. **Configurable webshop logo** in a checkout-owned top bar (`onepage.phtml`). Drive from config — reuse
   `design/header/logo_src` or add `nebula_checkout/general/logo` (+ sensible fallback). Skin-agnostic
   (`.c-*` + tokens).

3. **Back-to-shop link/button** in the same top bar (e.g. "Continue shopping" → base URL or the last category).

4. **Marketing content container(s)/blocks** — add layout containers in `checkout_index_index.xml` so a
   merchant can drop CMS blocks / trust badges / USPs into the checkout. Layout/CMS-driven, skin-agnostic.

5. **Configurable merchant notification banner** — admin-configurable text + on/off (ideally scheduling) under
   `nebula_checkout/*`; render in the checkout chrome. Vacation notice, delivery delay, cut-off times, etc.

6. **Classy success page** — redesign the order-success page: products bought, price, chosen delivery method,
   order number. **Later:** an order **status timeline** ("what happens next": confirmed → packed → shipped →
   delivered). Decide theme-vs-module ownership (see map above).

## Gotchas
- `unsetElement` must run at `layout_generate_blocks_after`, not in a block's `_prepareLayout` (corrupts the
  generation pass) — the observer already does this correctly; follow the pattern.
- Verify **both** `default` and `fylgja` skins for anything you add; the `shopify` add-on is commercial/separate.
- Keep the module **self-contained** — no dependency on `NftCore`/theme classes (that's the whole point of the
  standalone checkout). The variant-image fix added `ProductImage::itemUrl()` locally for this reason.
- Restore config to pre-session state when done (checkout skin was on `shopify` as of 2026-07-16).

## Context
- Backlog: [`checkout-theme-todos.md`](checkout-theme-todos.md).
- Prior session (how the header/footer bug + these TODOs were surfaced):
  `magento2-nft-devdocs/okf/sessions/2026-07-16-variant-image-minicart-checkout.md`.
- Checkout workstream pointer: `magento2-nft-devdocs/okf/workstreams/ws7-payments.md` (§ Related).
