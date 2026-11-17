# Checkout marketing blocks — plan (task 4)

Structured plan for **task 4** of the checkout-theme backlog: *marketing content
containers/blocks* so a merchant can place trust badges, USPs, guarantees and CMS
content into the checkout — Shopify-style. Captured 2026-07-16. Companion visual
mockup: [`checkout-marketing-blocks-mockup.html`](checkout-marketing-blocks-mockup.html).

Prereqs done: task 1 (chrome-less focused shell), tasks 2–3 (checkout-owned top bar
with logo + back-to-shop link). The checkout now owns its chrome, so it also owns the
space where marketing content belongs.

---

## 1. Why (the Shopify rationale)

Checkout is the highest-intent, highest-anxiety moment of the funnel. "Almost a fifth
of cart abandonments stem from a lack of trust" and long/uncertain checkouts drive the
rest. Shopify's higher-converting checkouts reduce that anxiety *in place* with small,
skimmable reassurance content — **not** more form fields. The recurring devices:

| Block | Typical zone | Why it converts |
|-------|-------------|-----------------|
| **USP / value strip** (icon + short text) | footer bar / under summary | Reassures on shipping, returns, support at a glance |
| **Trust & security badges** (payment logos, SSL seal) | above the pay button | Directly answers the "is my card safe?" objection |
| **Money-back / satisfaction guarantee** | order-summary aside | Removes purchase risk right next to the total |
| **Customer testimonial / rating** | above the CTA | Social proof reinforces the decision at the last step |
| **Announcement / notice banner** | top, under the logo bar | Cut-off times, promos (⇢ shared with task 5) |
| **Free-shipping progress bar** | order summary | Motivates AOV lift ("€8 away from free shipping") |
| **CMS content slot** | any zone | Merchant escape hatch — drop any CMS block, page-builder content, image |

Sources: Shopify Enterprise checkout-design guides, getshogun "17 checkout
customizations", foxecom checkout customization guide (see task prompt links).

Guardrail we keep: **checkout stays fast and uncluttered.** These are opt-in, content-
light, and never add a step. Payment/express blocks already have their own extension
points (`checkout.express`, `checkout.payment.extra`) — marketing blocks are separate.

---

## 2. Architecture — where each piece lives (answers "add to the shopify skin?")

Two concerns, split along the module's existing OSS/commercial seam:

**A. Zones + content = core (`magento2-checkout`, OSS).**
The *placement containers* and the *semantic block markup* live in the core, driven by
store config + CMS blocks. This keeps the standalone checkout useful on any theme, and
keeps marketing content skin-agnostic (semantic `.c-mkt-*` / `.c-usp` / `.c-trust`
classes against the `--checkout-*` token contract — same rule as the rest of the
checkout: zero markup change between skins).

**B. Visual *style presets* = a selectable option, extensible by skins (incl. the
commercial Shopify skin).**
Yes — the "multiple style options" become a **selectable config field**, and the preset
library is extensible exactly like skins are today. This mirrors the proven `SkinPool`
pattern:

- New `MarketingStylePool` (registered via `di.xml`), same shape as `SkinPool`.
- **Core** registers one baseline preset: `minimal`.
- **The commercial Shopify skin add-on** registers premium presets: `badges`, `cards`.
- Selected preset (`nebula_checkout/marketing/style`) just adds a wrapper class
  `c-mkt--{style}`; each preset is pure CSS keyed off that class (+ the tokens).

So: a merchant on the free checkout gets the `minimal` marketing look; installing the
Shopify skin unlocks `badges` / `cards` in the same dropdown — no template change, same
content, richer presentation. This is consistent with how a *skin* already works and
keeps the commercial value (premium presentation) in the paid add-on.

> Alternative considered: bake the marketing style into each *skin's* CSS (no separate
> selector). Rejected — the user wants **multiple** styles selectable independently of
> the skin, and a store may want e.g. the default skin with a `cards` marketing look.

---

## 2a. Reuse the StoreInfo modules (the comprehensive solution)

We already own two modules that solve USP + payment-mark *content*; reuse them as the
data + asset source instead of rebuilding config in the checkout. One configuration then
serves the **whole storefront** (footer, minicart, PDP, cart) **and** the checkout.

**`siteation/magento2-storeinfo-usps`** — merchant defines USP rows (icon + content) per
location via a native dynamic-rows admin field **with an icon picker**
(`Block/Adminhtml/Form/Field/Usps.php`). Framework-agnostic: plain Magento deps, a
`StoreInfoUsps` ViewModel (`ArgumentInterface`) returning `[{icon_name, content}]` per
location (`header / footer / cart / product / category / custom_1 / custom_2`), and its
own `usps.svg` sprite. The checkout consumes `getCartUsps()` (or a new `checkout` location
we add to the module) and renders `.c-usp` + `<use href="…usps.svg#icon">`. **No Hyvä.**

**`siteation/magento2-storeinfo-payments`** — `StorePayments::getPaymentMethods()`
auto-derives icon codes from the store's **active** gateways (merchant can exclude
methods; credit-card bundling; iDEAL/Wero; 3 icon styles: default / flat / mono). Icons
live in a separate package.

**`siteation/magento2-icons-payment` (framework-agnostic) — BUILT (phase 0, 2026-07-16).**
The icon SVG library (default/flat/mono, 40 marks) + a plain `Model\SvgIconRenderer`
(`renderHtml($icon, $class, $w, $h, $attrs)` reading the asset and inlining it, id-safe,
missing-icon safe) + plain `ArgumentInterface` view models `PaymentIcons`/`Flat`/`Mono`.
**No theme dependency** → renders on Luma, Hyvä, Nebula, or a standalone surface. This is
now the **canonical** package (single source of truth for the SVGs).

The only thing that genuinely needs Hyvä is **Hyvä-CMS icon authoring** (the picker +
`{{icon "payment/…"}}` tag). So `siteation/magento2-hyva-icons-payment` is reduced to an
**optional, thin Hyvä-CMS adapter**: it requires the agnostic package, repoints its
`SvgIcons` view models + `payment` prefix mapping at `Siteation_IconsPayment::svg`, and
its interface extends the agnostic one. Storefront (non-CMS) and checkout use the agnostic
package directly. The checkout payment-badges bridge depends only on
`magento2-icons-payment` + `magento2-storeinfo-payments` — **zero Hyvä**. (If Hyvä-CMS
payment-icon authoring isn't used, `magento2-hyva-icons-payment` can be dropped entirely.)

**Wiring = an optional bridge.** Core checkout keeps **no** dependency on these modules
(it ships a tiny built-in `icon|label` USP fallback so it works alone). A small bridge —
`nebula/magento2-checkout-storeinfo`, which *suggests* (not requires) the StoreInfo
modules — adds checkout layout that injects StoreInfo-backed blocks into the marketing
zones, with checkout-flavoured `.phtml` that consume the ViewModels but render in `.c-*` +
tokens (not the modules' Tailwind templates). Present ⇒ comprehensive; absent ⇒ fallback.

**Storefront NFT compatibility (parallel workstream).** Separately, the StoreInfo modules'
own storefront output targets stock Hyvä containers + Tailwind classes
(`bg-container-darker`, `text-primary`). On the NFT theme these need template/layout
overrides in `magento2-theme-frontend-nft` so they land in NFT's containers and use NFT's
token classes — same "consume the ViewModel, render in our classes" pattern, done once and
reused by the checkout bridge.

**Ownership summary**

| Concern | Module |
|---------|--------|
| USP content + admin + icon sprite | `magento2-storeinfo-usps` (exists, framework-agnostic) |
| Payment marks from active gateways | `magento2-storeinfo-payments` (exists) |
| Payment SVG library + agnostic renderer (canonical) | `magento2-icons-payment` (**built — Luma/Hyvä/Nebula/any**) |
| Optional Hyvä-CMS icon-picker adapter | `magento2-hyva-icons-payment` (thinned → requires the agnostic pkg) |
| Checkout zones + CMS slots + fallback + style presets | `magento2-checkout` (core) |
| Wire StoreInfo → checkout zones | `magento2-checkout-storeinfo` (**new bridge**, optional) |
| Premium `badges`/`cards` presets | `magento2-checkout-skin-shopify` (commercial) |
| StoreInfo storefront look on NFT | `magento2-theme-frontend-nft` (overrides) |

---

## 3. Placement zones (layout containers to add)

Add these containers to `view/frontend/layout/checkout_index_index.xml` (all rendered
via `getChildHtml()` in `onepage.phtml`, empty by default — same pattern as the existing
`checkout.express` / `checkout.payment.extra` / `checkout.summary.extra`):

| Zone | New container | Renders in | Default content |
|------|--------------|-----------|-----------------|
| **Z1 Top banner** | `checkout.banner` | under the top bar, full width | announcement/notice (⇢ task 5 reuses this) |
| **Z2 Summary aside** | `checkout.aside.extra` | below the order summary | guarantee, testimonial, USPs |
| **Z3 Above pay button** | `checkout.trust` | payment step, above "Place order" | trust & security badges |
| **Z4 Footer bar** | `checkout.footer` | bottom, full width | USP strip + policy links |

`checkout.summary.extra` already exists (gift options / order comment) — keep it for
add-ons; the new `checkout.aside.extra` is for merchant marketing so the two don't
collide.

Each zone renders a **stack of blocks**; a block is either a built-in renderer (config-
driven) or a CMS block (merchant content). Zones are skin-agnostic; the style preset +
skin decide the look.

---

## 4. Block library

Built-in block renderers (core), each a small `.phtml` + block class, each independently
toggleable and placeable. MVP set marked ✅; later marked ⏳.

- ✅ **USP / value strip** (`.c-usp`) — icon + short label rows. **Powered by
  `magento2-storeinfo-usps`** when installed (bridge); else a built-in `icon|label`
  fallback in core. Default zone: Z4 footer (+ optional Z2).
- ✅ **Trust & security badges** (`.c-trust`) — payment marks (from **active gateways** via
  `magento2-storeinfo-payments` + `magento2-icons-payment`, bridge) + an "SSL secured"
  seal (core). Default zone: Z3 above pay button.
- ✅ **Guarantee panel** (`.c-guarantee`) — money-back / satisfaction card (icon +
  heading + line). Config-driven copy. Default zone: Z2 aside.
- ✅ **CMS slot** (`.c-mkt-cms`) — a CMS-block dropdown per zone; renders the block.
  The flexible, page-builder-friendly escape hatch (core of "layout/CMS-driven").
- ⏳ **Testimonial / rating** (`.c-testimonial`) — quote + author + stars. Config or
  CMS. Zone: Z2 aside / above CTA.
- ⏳ **Announcement banner** (`.c-mkt-banner`) — Z1; built in task 5 (merchant
  notification) — design the markup here so task 5 slots straight in.
- ⏳ **Free-shipping progress** (`.c-ship-progress`) — needs cart-threshold math +
  reactive update; defer.

Icons: a tiny inline-SVG sprite of neutral line icons (truck, lock, arrow-return, chat,
shield, star) shipped by the module — no icon-font dependency, CSP-safe, `currentColor`.

---

## 5. Style presets (the selectable "multiple styles")

Three presets to start, applied to the USP/trust/guarantee blocks via the `c-mkt--*`
wrapper class. All consume the same `--checkout-*` tokens, so they track the active skin
and light/dark automatically.

| Preset | Registered by | Look |
|--------|--------------|------|
| **Minimal** (`minimal`) | core | Understated. Muted footer bar, small line icons, hairline dividers, no boxes. Shopify-clean default. |
| **Badges** (`badges`) | Shopify skin (commercial) | Bordered pills / chips; each USP + payment mark boxed. More prominent, retail feel. |
| **Cards** (`cards`) | Shopify skin (commercial) | Each item in a surface card with an accent-tinted icon. Bold DTC feel; guarantee/testimonial shine. |

All three are shown side-by-side in the mockup so we can pick.

---

## 6. Config surface (admin)

The checkout adds only *placement + presentation* config; **content lives in the StoreInfo
modules** (USP rows, payment-method selection) so it's configured once for the whole store.

New group `nebula_checkout/marketing/*` (Stores → Config → Siteation → Checkout
(Native) → **Marketing**):

- `style` — select, source = `MarketingStylePool` (minimal / badges / cards…).
- `show_usp` (Yes/No) + `usp_zone` (footer / aside) — content from StoreInfo USPs (or the
  built-in `icon|label` fallback textarea when the module is absent).
- `show_trust_badges` (Yes/No) + `badge_icon_style` (default / flat / mono) — marks from
  StoreInfo Payments' active-gateway list; no per-mark config needed here.
- `show_guarantee` (Yes/No) + `guarantee_title` / `guarantee_text`.
- `banner_cms_block` / `aside_cms_block` / `footer_cms_block` — CMS-block selectors per
  zone (flexible content).

Payment marks and USP rows are **not** re-entered here — they come from
`Stores → Config → Siteation → Payment Methods` and the StoreInfo USPs admin. Defaults
ship sensible sample copy (below) so the checkout looks complete out of the box with
`minimal`.

---

## 7. Sample content (defaults + mockup)

- **USPs:** `truck` "Free shipping over €50" · `lock` "Secure checkout" · `arrow-return`
  "30-day returns" · `chat` "Support 7 days a week".
- **Trust badges:** Visa · Mastercard · PayPal · iDEAL · Apple Pay · "256-bit SSL
  encrypted" (shield).
- **Guarantee:** "30-day money-back guarantee" — "Not happy? Return any item within 30
  days for a full refund."
- **Testimonial:** ★★★★★ "Easiest checkout I've used — order arrived in two days." —
  *Marieke, Utrecht*.
- **Banner (task 5 preview):** "🎁 Order before 22:00 for same-day dispatch."

---

## 8. Build phases (one focused session each)

0. **Split `magento2-icons-payment` (Hyvä-free)** out of `magento2-hyva-icons-payment`;
   make the latter a thin adapter. (Prereq for a Hyvä-free payment-badge bridge; can run
   in parallel with phase 1.)
1. **Zones + CMS slots + `minimal` preset** — **DONE 2026-07-16.** Four containers
   (`checkout.banner`/`checkout.trust`/`checkout.aside.extra`/`checkout.footer`) wired via
   `getChildHtml()` in `onepage.phtml`; per-zone CMS slots (`nebula_checkout/marketing/*_cms_block`
   + `ViewModel\Marketing`); `.c-mkt-*` base CSS. Verified on default+fylgja, 0 pageerrors.
   (The `MarketingStylePool` + style selector are deferred to phase 4, when there is more
   than one preset to choose.)
2. **`magento2-checkout-storeinfo` bridge** — **DONE + verified 2026-07-16.** USP strip
   (StoreInfo USPs → Z4) + trust badges (StoreInfo Payments + `magento2-icons-payment` →
   Z3), rendered in `.c-usp`/`.c-trust`/`.c-mark-logo` (contract added to core checkout.css).
   Verified default+fylgja+shopify: 19 real payment marks from active Mollie gateways + 4
   USP rows, 0 pageerrors. **Gotcha:** the bridge's `checkout_index_index.xml` must be
   excluded from `Nebula_LayoutStrip` via the bridge's `etc/di.xml` (self-registration
   pattern), else the NFT theme's layout strip drops its blocks. (Core `icon|label` USP
   fallback for the no-bridge case still TODO — optional, low priority.)
3. **Guarantee + Testimonial blocks** (core, config-driven). **DONE + verified 2026-07-16.**
   `Block\Marketing\Guarantee` + `Testimonial` into the `checkout.aside.extra` container,
   ifconfig-gated + self-guarding on empty copy; config
   `nebula_checkout/marketing/{show_guarantee,guarantee_*,show_testimonial,testimonial_*}`;
   `.c-guarantee`/`.c-testimonial` CSS in core skin. Verified default+fylgja, 0 pageerrors.
4. **`MarketingStylePool` + `badges`/`cards` presets in the Shopify skin add-on.** **DONE +
   verified 2026-07-16.** Core: `Model\MarketingStylePool` (mirrors `SkinPool`, registers
   `minimal`), `Config\Source\MarketingStyle`, `Config::getMarketingStyle()`,
   `Block\Checkout` loads the preset CSS + exposes `getMarketingStyleCode()`, template adds
   `c-mkt-style--<code>` to `.c-checkout`, `style` field in the Marketing group. Shopify skin:
   registers `badges` + `cards` with `marketing.badges.css` / `marketing.cards.css`.
   Verified on the **default** skin (skin-independent): minimal=base, badges=USP pills +
   badges.css loaded, cards=USP grid + cards.css loaded, 0 pageerrors.
5. **NFT storefront compatibility** — override StoreInfo templates in
   `magento2-theme-frontend-nft` (footer / minicart / PDP / cart) to NFT containers +
   tokens. (Parallel workstream; not required for checkout.)
6. **Later:** free-shipping progress bar; fold task 5 banner into Z1.

Each phase: verify both `default` + `fylgja` (and `shopify` when presets land), 0
pageerrors, restore config. Keep the **core** checkout self-contained — the StoreInfo
dependency lives only in the optional bridge.

---

## 9. Open questions (decide before phase 1)

1. ~~USP content input~~ **Resolved** — reuse `magento2-storeinfo-usps`' dynamic-rows +
   icon-picker admin. Core keeps an `icon|label` textarea only as the no-module fallback.
2. ~~Icon set~~ **Resolved** — StoreInfo USPs ship their own `usps.svg` sprite; payments
   ship the SVG library (now via the Hyvä-free `magento2-icons-payment`). No new icons.
3. **Preset scope** — do `badges`/`cards` belong only in the commercial Shopify skin, or
   should one richer preset also ship free to show the mechanism? *Recommend: `minimal`
   free, `badges`+`cards` commercial.* — **still to confirm.**
4. ~~Payment marks / licensing~~ **Resolved** — reuse `magento2-storeinfo-payments`
   (auto from active gateways) + the Siteation-maintained icon library. No CMS-logo
   workaround needed; the "SSL secured" seal ships in the core checkout.
5. **New — package/repo layout** — confirm launching **`siteation/magento2-icons-payment`**
   (Hyvä-free) + the **`nebula/magento2-checkout-storeinfo`** bridge as their own repos
   (vs. folding the bridge into the checkout module as a soft-dep). *Recommend separate
   repos, matching the module-per-repo convention.*
6. **Task 5 overlap** — add the empty Z1 `checkout.banner` container now, content in task
   5. *Recommend yes.*
