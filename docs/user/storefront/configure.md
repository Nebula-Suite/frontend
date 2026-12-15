---
title: Configure the storefront
description: "Pick a skin, brand colour, light/dark mode, component variants and logo for the Nebula Storefront, all from the Magento admin, no developer required."
template: reference
edition: free
related:
  - /storefront/user/storefront/rollout/
  - /storefront/user/storefront/accessibility/
  - /storefront/developer/architecture/theming/
---

Almost everything about how Nebula Storefront looks is set from the Magento admin, under:

**Stores > Configuration > Nebula > Nebula Storefront**

Every setting here is **store-view scoped**, so different store views can look different. Changes apply without a code deploy or asset rebuild.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#skin">Skin</a></h3>
<p class="card-body">Pick one look for the whole store.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#appearance">Appearance</a></h3>
<p class="card-body">Brand colours and light or dark mode.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#design-tokens">Design tokens</a></h3>
<p class="card-body">Fine tune colours, corners and shadows.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#fonts">Fonts</a></h3>
<p class="card-body">Heading and body fonts served from your own domain.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#skin-campaigns-pro">Skin campaigns (Pro)</a></h3>
<p class="card-body">Change the look for a period, then switch back.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#component-variants">Component variants</a></h3>
<p class="card-body">Header, menu, footer and product card designs.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#logo">Logo</a></h3>
<p class="card-body">Dark mode and monochrome logos.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#catalog-options">Catalog options</a></h3>
<p class="card-body">Filter and product card toggles.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#how-changes-take-effect">How changes take effect</a></h3>
<p class="card-body">Why a change shows on the next request.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>


<section class="panel">

## Skin

The **Skin** section has one setting:

- **Active Skin**, choose the whole visual style of the storefront. Leave it on *Shipped default* for the standard look, or pick a shipped skin. A skin resets colours, geometry and component defaults in one choice.

The theme ships two skins: the default and **midnight**, a demo skin with an indigo brand colour and rounder surfaces. Your developer can add more, from a child theme or a module, and they appear in the same list. Every skin uses the same stylesheet. A skin is a set of token values, default component variants and layout options, so switching changes the look and the component defaults, not the features, and is safe on a live store.

The screenshots below show the Beauty demo skin, which has a plum and pink brand colour, not midnight.

![The storefront start page with the Beauty demo skin applied, plum and pink](../images/storefront/home-light.png)
![The storefront start page with the Beauty demo skin applied, plum and pink](../images/storefront/home-dark.png)

:::tip
Changing the skin clears the storefront's page cache automatically, so the new look appears immediately. If you are looking at a page that was cached before the change and it still looks old, reload it.
:::

</section>

<section class="panel">

## Appearance

The **Appearance** section controls colour and mode:

- **Primary / Secondary / Tertiary Brand Color**, your brand palette. The primary colour re-themes buttons, links and accents across the store; the neutrals stay legible automatically in both light and dark mode.
- **Default Color Mode**, whether new visitors start in light or dark.
- **Show Light/Dark Toggle**, show or hide the header control that lets a shopper switch modes (their choice is remembered).

![The storefront header with the light and dark toggle next to the store switcher](../images/storefront/header-light.png)
![The storefront header with the light and dark toggle next to the store switcher](../images/storefront/header-dark.png)

</section>

<section class="panel">

## Design tokens

**Design Tokens** fine tunes the look of the whole store without a developer. Every field is optional; leave one blank and the theme's own value stays.

- **Text Color** and **Muted Text Color**: a colour such as `#1f2937`. One colour is enough: a dark colour is used in light mode and a light colour in dark mode, and the other mode keeps the theme's value. To set both yourself, write `light-dark(#111827, #f3f4f6)`, light first.
- **Border Color**: one colour for both modes, or `light-dark(…, …)` for one per mode.
- **Control Corner Radius** (buttons, inputs) and **Card Corner Radius**: a length such as `6px`, `0.5rem`, or `0` for square corners.
- **Card Shadow** and **Popover Shadow**: a shadow such as `0 1px 3px rgb(0 0 0 / 0.2)`, or `none`.

A value the theme cannot use (a typo, a missing unit) is ignored rather than breaking the page, so if a change does not show, check the value. Like the brand colours, tokens can differ per website or store view, and saving clears the page cache so the change shows at once.

With Storefront Pro, the **Appearance** section starts with **Import a Token File**. Choose a JSON file exported from a design tool (DTCG, Figma with Tokens Studio, or Style Dictionary). Tokens whose names match a field here, such as `color-primary` or `radius-control`, fill that field; the panel lists any token it skipped and why. The file is not kept, and nothing changes until you click **Save Config**.

Below it, **Export Tokens** downloads the colours, fonts and tokens of the store view you are editing as a design token file, for Figma and other design tools. Edit it there, then import the file above to bring the changes back. The panel lists what the file could not hold, such as dark mode colours.

</section>

<section class="panel">

## Fonts

The **Appearance** section also sets the font for headings and the font for body text. Each has the same fields:

- **Heading Font** / **Body Font**: the family name, such as `Inter` or `Playfair Display`. Leave it blank to keep the skin's own font.
- **Font Source**: where the font comes from. Choose Fontsource (the default), Google Fonts, Bunny Fonts or Fontshare, or **Uploaded file** to use a font file you own.
- **Font File**: shown for **Uploaded file** only. Upload one `woff2` file.
- **Font Weights**: single weights such as `400, 700`, or a range such as `100 900` for a variable font. Fontsource and Google Fonts serve ranges. An uploaded file takes one weight or one range. The defaults are `700` for headings and `400, 700` for body text.
- **Font Styles**: normal, italic, or both.
- **Font Fallback**: sans serif, serif or monospace. It shows while the font loads and is sized to match it, so the page does not shift when the font arrives.
- **Preload Font**: starts the download before the stylesheets. Leave it on for one or two weights, and turn it off when you list many weights or styles.

Saving downloads the font files into `pub/media/nebula/fonts` and serves them from your own domain. Shoppers' browsers never contact a font host, so no visitor data goes to Google or any other provider. Your server contacts the provider only when you click **Save Config**.

If a font cannot be used (a misspelled name, a weight the font does not have, a missing file), the save shows a message naming the heading or body font and the problem, and the storefront keeps its previous fonts.

To size the fallback of an uploaded file, the server reads the `woff2` file, which needs the PHP `brotli` extension. Without it the font is still used, the save shows a note, and the fallback is not size matched, so text can shift slightly when the font arrives.

Fonts follow the usual scopes. A store view can set its own heading or body font, and a store view that sets nothing uses the website or default font. Saving clears the page cache, so the new font shows on the next page load.

Use only fonts you are licensed to use on the web, and check the licence of any file you upload.

</section>

<section class="panel">

## Skin campaigns (Pro)

A skin campaign changes the look of chosen store views for a period, for example a dark skin for Black Friday or a red accent for the holidays, and switches back by itself. Find them under **Content > Design > Skin Campaigns**.

<p><button type="button" class="btn" commandfor="conf-campaign" command="show-modal" aria-haspopup="dialog" aria-label="Show the steps for creating a skin campaign">Show the steps</button></p>

<dialog id="conf-campaign" class="doc-dialog" aria-labelledby="conf-campaign-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="conf-campaign-title">Create a skin campaign: steps</h2>
<button type="button" class="btn" commandfor="conf-campaign" command="close">Close</button>
</div>
<div class="doc-dialog-body">

1. Click **Add Skin Campaign** and give it a **Name** (only you see it).
2. Choose a **Skin**, or keep the store's skin and only change colours. Optionally choose a **Home Page**: a CMS page, such as a Black Friday landing page, that the store shows on its home address while the campaign runs. The page keeps its own address as well. A store view where that page is disabled or not assigned keeps its own home page. The campaign grid and the **Skin** section here warn when a page has been disabled or unassigned since you saved, and saving a home page without a skin warns that it is shown with the store's own skin.
3. Choose the **Store Views** it applies to.
4. Set **Starts** and **Ends** in store time. Leave **Starts** empty to begin as soon as you save; leave **Ends** empty for no end.
5. Under **Design Tokens**, fill only what should change. Empty fields keep the store's own value. **Import a Token File** fills these fields from a design tool export.
6. Save. Back on the campaign, **Preview on Storefront** opens the store in a new tab with the campaign applied, for you only, whatever its dates. The link works for 30 minutes and shows the page it opens; the last saved version is what you see.

</div>
</dialog>

Two enabled campaigns cannot run on the same store view at the same time: the second is refused when you save, with the name of the first. The grid shows each campaign as **Running**, **Scheduled**, **Ended** or **Disabled**, and you can enable, disable or delete several at once.

While a campaign runs, the **Skin** section here says so, with its end date. Its skin, tokens and home page win over the settings for its store views, and the store returns to them when it ends.

A campaign with a skin shows that skin's own look. The store view's colours, Design Tokens and header and footer background settings do not apply while it runs, only the skin and the campaign's own tokens. The campaign form lists, under **Skin**, which of these settings are set aside on its store views, and the **Skin** section here does the same. A campaign without a skin only changes the tokens it fills in and keeps the rest of the store's settings.

A campaign is refused when its colours put text below WCAG AA (4.5:1) on any of its store views, in light or dark mode. The message names the pair, for example text on the page background, and its ratio. A pair the skin or store already fails on its own does not block the save, it shows as a notice.

:::caution
Campaigns switch on time only when Magento cron runs. If cron has been silent for more than 10 minutes, the campaign grid shows a warning; until cron runs again, cached pages keep their old look.
:::

</section>

<section class="panel">

## Component variants

The **Components** section swaps the design of four regions independently:

- **Header**, **Menu**, **Footer**, and **Product Card**.

Each offers the designs shipped for that region. A skin can also set its own defaults for these, so picking a skin may change them; an explicit selection here always wins.

</section>

<section class="panel">

## Logo

The **Logo** section covers branding assets:

- **Dark-Mode Logo Image**, an alternate logo used when the store is in dark mode.
- **Monochrome Header Logo** / **Monochrome Footer Logo**, render the logo as a single tone (useful on busy or dark surfaces).
- **Show Logo In Footer** and **Footer Logo Image**, control the footer logo independently of the header.

</section>

<section class="panel">

## Catalog options

The **Catalog** section has presentation toggles for listing and product pages, such as:

- **Expand First Layered Navigation Filter**, open the first filter group by default.
- **Show Swatches On Product Cards** and **Show Buy Button On Product Cards**, how much to surface directly on a listing card.

![A category page with filters on the left and product cards in a grid](../images/storefront/category-light.png)
![A category page with filters on the left and product cards in a grid](../images/storefront/category-dark.png)

</section>

<section class="panel">

## How changes take effect

Selections are read when a page renders and are cached with the page. Nebula Storefront invalidates the affected caches automatically when you save a render-affecting setting, so the storefront reflects your change on the next request. If you have a browser tab already open, a hard refresh picks up the new look.

</section>
