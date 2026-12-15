---
title: Choosing a skin
description: "The skins that ship with Nebula Storefront and the sample shop side by side, what each one suits and how to switch."
template: concept
edition: free
related:
  - /storefront/user/storefront/configure/
  - /storefront/user/storefront/rollout/
  - /storefront/user/storefront/shopper-tour/
  - /storefront/developer/architecture/skins/
---

A skin is one choice that sets the colours, corners, fonts and default component designs of the whole storefront. It changes how the shop looks, not what it does, so switching is safe on a live store. This page shows the skins that ship today and says what each one suits.

## Where to start

Pick the skin to look at.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#default">Default</a></h3>
<p class="card-body">Neutral, for your own brand colour.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#midnight">Midnight</a></h3>
<p class="card-body">Indigo and rounded.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-sample-shop-skins">Sample shop skins</a></h3>
<p class="card-body">Three complete trade shop looks.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#switch-a-skin">Switch a skin</a></h3>
<p class="card-body">Where to pick it, and what it keeps.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Default

The theme's own look, with no overrides. It is the starting point for a shop that sets its own **Primary Brand Color**, fonts and design tokens, and it suits a brand that wants a quiet frame around its products. Choose it when you want the bare theme and nothing else.

</section>

<section class="panel">

## Midnight

A demo skin that ships with the theme. It uses an indigo brand colour, rounder buttons and cards, the compact header, the inline menu, the columns footer and the framed product card. It suits a shop that wants a softer, app like feel. It also shows how much a skin changes in one step.

![The home page with the Midnight skin, an indigo hero and rounded surfaces](../images/storefront/skin-midnight-light.png)
![The home page with the Midnight skin, an indigo hero and rounded surfaces](../images/storefront/skin-midnight-dark.png)

This shot comes from a different demo store than the three below, so its content differs. Compare the colours and shapes, not the content.

</section>

<section class="panel">

## The sample shop skins

The Free sample shop ships three more skins, all for its fictional trade supplier Brandt Supply. They are complete looks: colours, fonts, and a chosen set of component designs (compact header, inline menu, columns footer, framed cards, thumbnails below the gallery, product details as tabs). They suit a trade or hardware shop with a practical, no fuss feel, and they are a good model for how far a skin can go. The [sample shop](/sample/) pages explain the shop itself.

### Brandt Supply

A warm orange accent on a light, stone coloured page. The shop's own look, using only Free component designs.

![The Brandt Supply home page in the sample skin, with an orange accent](../images/storefront/skin-sample-light.png)
![The Brandt Supply home page in the sample skin, with an orange accent](../images/storefront/skin-sample-dark.png)

### Harbour

Deep teal. Calmer and more technical, and it suits a shop that sells to professionals.

![The Brandt Supply home page in the Harbour skin, with a deep teal hero](../images/storefront/skin-harbour-light.png)
![The Brandt Supply home page in the Harbour skin, with a deep teal hero](../images/storefront/skin-harbour-dark.png)

### Orchard

Plum. Warmer and more personal, and it suits a shop with a craft or home feel.

![The Brandt Supply home page in the Orchard skin, with a plum accent](../images/storefront/skin-orchard-light.png)
![The Brandt Supply home page in the Orchard skin, with a plum accent](../images/storefront/skin-orchard-dark.png)

</section>

<section class="panel">

## Switch a skin

1. Go to **Stores > Configuration > Nebula > Nebula Storefront** and open **Skin**.
2. Switch the scope to the store view you want to change.
3. Set **Active Skin**. The first option, **Shipped default**, follows whichever skin the release ships as its default.
4. Click **Save Config**.

The skin shows on the next page load, because saving clears the page cache. No deploy or rebuild is needed.

A skin is the base, and your own settings go on top of it. A **Primary Brand Color** or a choice under **Components** still wins over what the skin sets. So you can pick a skin and then change only the accent colour. To go back to the skin's own look, clear those fields.

Skins follow the store view scope, so one shop can show a different skin per store view. See [Roll out per store](/storefront/user/storefront/rollout/). A developer can add skins from a child theme or a module, and they appear in the same list. See [Skins](/storefront/developer/architecture/skins/).

</section>
