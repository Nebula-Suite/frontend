---
title: Mobile checkout
description: "What a shopper sees when checking out on a phone, and the checkout settings a shop owner can change."
template: concept
edition: free
related:
  - /storefront/user/storefront/shopper-tour/
  - /storefront/user/storefront/configure/
  - /storefront/user/storefront/accessibility/
---

On a phone the checkout is a single column page built for one thumb: a slim top bar, the form, and the order summary folded into a bar the shopper can open. This page shows that flow and lists the checkout settings you can change.

## Where to start

Pick what you want to know.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-the-shopper-sees">What the shopper sees</a></h3>
<p class="card-body">From the cart to the form.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-you-can-set">What you can set</a></h3>
<p class="card-body">Checkout logo, skin and success page.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#payment-gateways-that-redirect">Redirecting gateways</a></h3>
<p class="card-body">Where the shopper goes after paying.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## What the shopper sees

The cart keeps the item, quantity controls and the order summary in one column. The **Proceed to Checkout** button sits under the totals.

![The shopping cart on a phone, with the item, quantity controls and the order summary stacked](../images/storefront/mobile-cart-light.png)
![The shopping cart on a phone, with the item, quantity controls and the order summary stacked](../images/storefront/mobile-cart-dark.png)

Checkout then replaces the site header and footer with a top bar that holds the logo and a **Continue shopping** link. The form follows in one column. A shopper first gives contact and delivery details and picks a shipping method. Choosing **Continue to payment** folds that step into a short line with an **Edit** link and reveals the payment step below it. There is no numbered stepper.

![The checkout on a phone with the contact and delivery form in one column](../images/storefront/mobile-checkout-light.png)
![The checkout on a phone with the contact and delivery form in one column](../images/storefront/mobile-checkout-dark.png)

On screens narrower than 1024px the order summary does not take a column of its own. It becomes a bar that shows the total, and a tap opens the items, totals, discount code field and a link back to the cart. On a wide screen it stays open beside the form.

![The checkout order summary opened on a phone, with the item, totals and a discount code field](../images/storefront/mobile-summary-light.png)
![The checkout order summary opened on a phone, with the item, totals and a discount code field](../images/storefront/mobile-summary-dark.png)

</section>

<section class="panel">

## What you can set

All checkout settings are under **Stores > Configuration > Nebula > Checkout (Native)**, and every one is store view scoped. They apply to phones and wide screens alike, because the checkout is one layout that adapts.

**General**

- **Native Checkout Active**: Yes uses the Nebula checkout on `/checkout`. Keep it on Yes with Nebula Storefront, because the stock Magento checkout is not available on that theme.
- **Checkout Skin**: the look of the checkout. **Default** is the finished one. **Fylgja** is a scaffold that is still in progress. A skin add-on adds its own entry to the list.
- **Checkout Logo**: the logo in the checkout top bar. Left empty, it reuses the theme logo from **Content > Design > Configuration**, and with neither set the store name shows as text. Choose a logo that stays readable when small, because it is shown small on a phone.
- **Show "Continue Shopping" Link**: shows or hides the link in the top bar that returns to the home page.

**Marketing**

- **Marketing Style**: how the trust and value blocks around the checkout are presented. **Minimal** ships with the checkout, and add-ons can add more.

**Success Page**

- **Native Success Page**: Yes shows the checkout's own order confirmation with items, totals and the order number. No shows the theme's standard page.
- **Show Order-Status Timeline**: shows a progress line from placed to delivered on the confirmation page. It appears only when **Native Success Page** is Yes.

:::note
The settings for payment marks and a USP strip, **Show Payment / Trust Badges** and **Show USP / Value Strip**, come from the checkout StoreInfo add-on. They appear in the same section only when that package is installed.
:::

</section>

<section class="panel">

## Terms and conditions

Magento's own terms and conditions appear in the payment step, above the **Place order** button. Turn them on with **Stores > Configuration > Sales > Checkout > Checkout Options > Enable Terms and Conditions** and write the texts under **Stores > Settings > Terms and Conditions**. Each text can be limited to certain store views.

- **Applied: Manually** shows a checkbox. The order is only placed once the shopper has ticked it, and a shopper who forgets is taken to the box with a message.
- **Applied: Automatically** shows the text without a checkbox.

The content of each text opens under **Read the full text**.

</section>

<section class="panel">

## Payment gateways that redirect

Most payment methods tell the checkout where to send the shopper after the order is placed. For the few that do not, **Payment > Payment Gateway Redirect Map** takes one `method_code=route/path` per line, for example `mollie_methods_ideal=mollie/checkout/redirect`. Ask your developer or payment provider for the method code. It is only needed for gateways that do not declare their own redirect.

</section>

## Test it on a phone

Place a test order on a real phone, or in the browser's device mode, with a payment method you use in production. Check that the logo is readable, that the summary bar shows the right total, and that the shopper lands on the confirmation page after paying.
