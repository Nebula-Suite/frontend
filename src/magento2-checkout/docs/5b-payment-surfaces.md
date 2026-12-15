# 5b: Payment & fulfilment surfaces (design)

**Status: design only.** Most of these need live gateway/carrier credentials to build and verify, so this
captures the architecture; implementation lands per-integration when keys are available.

The through-line: **everything here is an add-on that injects into the core's extension points, the core
checkout template and component do not change.** The core already (a) renders payment methods *generically*
off Magento's native data (never switches on a method code), (b) passes `additional_data` / `po_number` /
`agreement_ids[]` straight through `PaymentInformation`, (c) resolves a post-order redirect via
`CheckoutRedirectResolverInterface`, and (d) exposes three layout extension points:
`checkout.express`, `checkout.payment.extra`, `checkout.summary.extra`.

## Extension-point map

| Surface | Extension point | Core change? |
|---|---|---|
| Express checkout (Apple/Google/Shop Pay, PayPal) | `checkout.express` | none |
| In-page card fields / wallets / 3DS mount | `checkout.payment.extra` (x-show on `paymentMethod`) | none |
| Vault (saved cards) | payment method list (native) + `checkout.payment.extra` | none |
| In-store pickup | shipping step (see below) | small, additive |
| Multishipping | distinct flow / route | separate |

## Per-surface design

### 1. In-page SDK card fields (Stripe / Adyen / Braintree)
An add-on module ships a block into `checkout.payment.extra`, `x-show="paymentMethod === '<code>'"`. On mount
it initialises the gateway SDK and renders its hosted fields into a div. It listens for the core's place-order
(a `place-order:before` hook we add to the component, see "Component hooks" below), tokenises, and writes the
token into the payload the component already sends (`additional_data`). No redirect needed for inline flows;
3DS challenges either use the gateway's in-page modal or fall through to the redirect resolver.
**Needs:** a CSP `script-src` whitelist entry per SDK host (each add-on ships its own `csp_whitelist.xml`).

### 2. Express checkout (Apple Pay / Google Pay / Shop Pay / PayPal Smart Buttons)
Buttons render into `checkout.express` (top of page). These run their OWN mini-flow: the wallet returns an
address + payment token, which an add-on controller turns into a placed order (reusing Magento's express
service contracts). This is largely independent of the step machine, it's a "skip the form" path. The
Shopify skin's roadmap wires the visual slot; the functional buttons are per-wallet add-ons.
**Needs:** wallet credentials + domain verification (Apple Pay), CSP entries, HTTPS.

### 3. Vault (saved cards)
Saved tokens surface as normal entries in the generic payment method list (Magento's Vault provides them as
payment methods), so they appear with no core change; selecting one posts its `public_hash` via
`additional_data`. A "save this card" checkbox rides `checkout.payment.extra`.

### 4. 3-D Secure
Two paths, both already supported by the core's generic flow: (a) redirect PSPs → the existing
`CheckoutRedirectResolverInterface` / `order_place_redirect_url` sends the shopper to the challenge; (b)
in-page challenge → the SDK add-on (surface 1) opens the gateway's 3DS modal before completing. No core change.

### 5. In-store pickup
Additive to the shipping step. An add-on adds a "Pick up in store" toggle (into a new small extension point
in the shipping card, or `checkout.express`-adjacent) that swaps the address form for a store selector
(à la Solid Checkout's `PickupPoints` / `PickupMap`), and posts the in-store-pickup shipping method + selected
source. This is the one surface that wants a *small, additive* core hook (a shipping-step slot); design it as
`checkout.shipping.extra` when built.

### 6. Multishipping
A genuinely distinct flow (multiple addresses per item), not the single-page checkout. Keep Magento's
multishipping (the Nebula Storefront theme already has native multishipping templates) as a separate route, or build a
native multi-address flow later. Out of scope for the single-page module; link to it from the cart.

## Component hooks (the one small core addition these need)
To let payment add-ons participate in place-order without overriding the component, add two optional hooks to
`nftCheckout`:
- a `place-order:before` async barrier, the component awaits registered async callbacks (e.g. tokenise
  card, run 3DS) before posting, and lets them contribute to `additional_data`;
- a `payment:selected` event, fires when `paymentMethod` changes, so an SDK mounts/unmounts.

Implement as a tiny pub/sub on the component (`window.dispatchEvent` + a registry), CSP-safe, so add-ons
listen without importing the bundle. This is the only core change 5b needs, and it's generic (not
per-gateway).

## Packaging & commercial fit
Each gateway/wallet = its own add-on module injecting into the extension points, shipping its own
`csp_whitelist.xml` and (if in-page) a tiny JS bundle. This mirrors the skin add-on pattern
(`nebula/magento2-checkout-skin-shopify`) and Solid Checkout's provider-registry model, a clean basis for
a paid "payments pack" or per-gateway add-ons on top of the free core.

## Blocked-on
Sandbox credentials for each target (Mollie is keyed but pending account verification; PayPal/Adyen/Stripe
/Braintree/wallets need accounts). Until then this stays design-only; the extension points + generic
rendering mean no core rework when they land.
