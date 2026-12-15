---
title: A tour of what shoppers see
description: "Walk through the home page, category, product, cart and checkout as a shopper sees them, and where in the admin each part is set."
template: concept
edition: free
related:
  - /storefront/user/storefront/choose-a-skin/
  - /storefront/user/storefront/mobile-checkout/
  - /storefront/user/storefront/configure/
---

This is the storefront from the shopper's side, in the order a visit usually goes: home, category, product, cart, checkout. Each stop names the admin settings that change it. The shots come from the Brandt Supply sample shop in light and dark mode, and a shopper sees the mode that your **Default Color Mode** and their own toggle choose.

## Where to start

Pick the stop you want to look at.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#home">Home</a></h3>
<p class="card-body">Header, hero and the first impression.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#category">Category</a></h3>
<p class="card-body">Filters and product cards.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#product">Product</a></h3>
<p class="card-body">Gallery, price and details.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cart">Cart</a></h3>
<p class="card-body">Items, totals and the way on.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#checkout">Checkout</a></h3>
<p class="card-body">A focused page with no site menu.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Home

A shopper lands on the header, the home page content and the footer. The header holds the logo, the menu, search, the light and dark toggle, the account and wishlist icons and the cart. Above it sits an optional announcement bar for short messages such as delivery terms.

![The Brandt Supply home page with the announcement bar, header and a large hero](../images/storefront/tour-home-light.png)
![The Brandt Supply home page with the announcement bar, header and a large hero](../images/storefront/tour-home-dark.png)

What you set, under **Stores > Configuration > Nebula > Nebula Storefront**:

- **Skin > Active Skin** changes the colours, corners and fonts of every page at once. See [Choosing a skin](/storefront/user/storefront/choose-a-skin/).
- **Announcement Bar > Alignment** places the messages. The messages themselves come from **Siteation > Store Usps > Header Usps**.
- **Components > Header**, **Menu** and **Footer** swap the design of those regions.
- **Components > Header Search Placeholder** and **Header Search Button** change the search field.
- **Newsletter Band > Show Newsletter Band** shows or hides the sign up band above the footer.

The hero and other home page content is normal Magento CMS content, edited under **Content > Pages**.

</section>

<section class="panel">

## Category

A category page has the product grid, with filters beside it on a wide screen. Cards show the image, name and price, and can show swatches and a button. On a phone the filters fold behind a button.

![A category page with filters on the left and product cards in a grid](../images/storefront/tour-category-light.png)
![A category page with filters on the left and product cards in a grid](../images/storefront/tour-category-dark.png)

What you set:

- **Components > Product Card** picks the card design.
- **Catalog > Show Swatches On Product Cards** and **Show Buy Button On Product Cards** decide how much a card shows.
- **Catalog > Expand First Layered Navigation Filter** opens the first filter group.

</section>

<section class="panel">

## Product

The product page has the gallery, the name, price and options, the add to cart button and the product details. Configurable products show swatches or dropdowns that update the price and gallery without reloading.

![A product page with the gallery on the left and price and add to cart on the right](../images/storefront/tour-product-light.png)
![A product page with the gallery on the left and price and add to cart on the right](../images/storefront/tour-product-dark.png)

What you set:

- **Components > Product Gallery** picks the gallery layout.
- **Components > Product Details** shows the details as tabs or as stacked sections.
- **Catalog > Category Path In Product Breadcrumbs** adds the category to the breadcrumb trail.

</section>

<section class="panel">

## Cart

The cart lists each item with its quantity, price and edit and remove controls. The order summary sits beside it, with the totals, a discount code, a shipping estimate and the **Proceed to Checkout** button. After adding a product, the mini cart in the header shows the item count.

![The shopping cart with one item and the order summary on the right](../images/storefront/tour-cart-light.png)
![The shopping cart with one item and the order summary on the right](../images/storefront/tour-cart-dark.png)

What you set:

- **Components > Account and Cart Display** opens the mini cart as a popover or a side panel.
- **Cart > Show Delivery Row In Cart Totals** adds a delivery line to the totals.
- **Cart > Empty Cart Title**, **Empty Cart Message** and **Empty Cart Button Text** change what an empty cart says.

</section>

<section class="panel">

## Checkout

Checkout is its own focused page: the site header and footer give way to a slim top bar with the logo and a **Continue shopping** link. The shopper fills in contact and delivery details on the left and sees the order summary on the right. The page continues to payment and then to the order confirmation. See [Mobile checkout](/storefront/user/storefront/mobile-checkout/) for the phone layout and the checkout settings.

![The checkout with contact and delivery fields on the left and the order summary on the right](../images/storefront/tour-checkout-light.png)
![The checkout with contact and delivery fields on the left and the order summary on the right](../images/storefront/tour-checkout-dark.png)

Checkout has its own settings under **Stores > Configuration > Nebula > Checkout (Native)**.

</section>

## What you do not need to do

Every setting above is store view scoped, applies on the next request and needs no deploy or rebuild. To give another store view a different look, see [Roll out per store](/storefront/user/storefront/rollout/).
