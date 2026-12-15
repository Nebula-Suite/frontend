---
title: Skin tokens
description: "The banner and component option tokens a skin can set from its tokens object with no CSS of its own."
template: reference
edition: free
related:
  - /storefront/developer/architecture/skins/
  - /storefront/developer/architecture/theming/
---

These tokens are unset by default, and an unset token renders exactly what Nebula Storefront renders without it. A skin sets any of them in the `tokens` object of its manifest (see [Manifest reference](/storefront/developer/architecture/manifest-reference/)).

## Banner tokens

A skin restyles the banner from its `tokens` with no CSS of its own. Each token below is unset by default, which keeps the stock banner.

| Token | Effect |
| --- | --- |
| `--banner-caption-scrim` | Background behind the photo captions, such as `linear-gradient(to top, rgb(0 0 0 / 0.55), transparent)`. Pair it with `--banner-caption-color` and `--banner-caption-padding`. |
| `--eyebrow-letter-spacing` | Tracking of every eyebrow, theme and Pro. Unset, each keeps its own value (`0.08em` to `0.2em`). |
| `--banner-eyebrow-size`, `--banner-eyebrow-letter-spacing` | The banner eyebrow only. Unset, it follows `--eyebrow-size` and `--eyebrow-letter-spacing`. |
| `--banner-title-size-md` | Title size from 768px. Unset, `--banner-title-size` holds at every width. |
| `--banner-default-title-size-md` | Title size from 768px in the default banner, ahead of `--banner-title-size-md`. |
| `--banner-default-accent-display` | `block` puts the accent phrase of the default banner on its own line. |
| `--banner-subtitle-measure` | Maximum width of the subtitle, such as `36ch`. |
| `--accent-color` | Colour of the accent phrase in every title (banner, heading, card). |

## Component option tokens

Some component looks are options a skin switches on through `tokens` alone. Each one is unset by default, and an unset token renders exactly what Nebula Storefront renders without it.

<details>
<summary>Show the component option tokens</summary>

| Token | What it does |
| --- | --- |
| `--link-arrow` | Arrow after a CMS card link and a subcategory link |
| `--control-height` | Minimum height of every input, select, `.btn` and the qty box, such as `3rem`. The card button, newsletter band and header search fall back to it when their own height token is unset |
| `--hero-overlay` | Top background layer of the home hero, in place of its glow, such as `linear-gradient(to right, rgb(21 43 36 / 0.75), rgb(21 43 36 / 0.25), transparent)` |
| `--banner-btn-arrow`, `--banner-link-arrow` | Arrow after the banner primary button and the banner text link |
| `--card-btn-bg`, `--card-btn-color`, `--card-btn-border-width`, `--card-btn-stroke`, `--card-btn-hover-bg`, `--card-btn-hover-color`, `--card-btn-hover-stroke`, `--card-btn-py`, `--card-btn-px`, `--card-btn-min-size`, `--card-btn-font-size`, `--card-btn-line-height` | The primary button inside a `.card` (the product card add to cart) |
| `--newsletter-band-bg`, `--newsletter-band-fg`, `--newsletter-band-muted`, `--newsletter-band-border`, `--newsletter-band-margin`, `--newsletter-band-py` | Newsletter band surface, text colours, top border, gap above and vertical padding |
| `--newsletter-band-eyebrow-color`, `--newsletter-band-eyebrow-weight`, `--newsletter-band-heading-size`, `--newsletter-band-text-size` | Newsletter band copy. Set the eyebrow colour when the band background is the brand colour |
| `--newsletter-band-form-width`, `--newsletter-band-consent-width`, `--newsletter-band-control-height`, `--newsletter-band-input-bg`, `--newsletter-band-input-stroke`, `--newsletter-band-measure` | Newsletter band form and consent note width, input and button height, input fill and border, and the copy column width under the `newsletter-band: centered` flag |
| `--newsletter-band-btn-bg`, `--newsletter-band-btn-color`, `--newsletter-band-btn-hover-bg`, `--newsletter-band-btn-font-size`, `--newsletter-band-btn-wrap`, `--newsletter-band-btn-arrow`, `--newsletter-band-btn-arrow-gap` | Newsletter band subscribe button. Set the fill when the band background is the brand colour |
| `--card-framed-radius`, `--card-framed-padding`, `--card-framed-hover-shadow` | Corner radius, inner padding and pointer hover shadow of the `framed` product card |
| `--nebula-card-padding`, `--nebula-card-title-size`, `--nebula-card-title-weight`, `--nebula-card-title-letter-spacing` | Boxed CMS card body padding (only where the author kept the default) and title |
| `--nebula-card-eyebrow-font`, `-size`, `-weight`, `-letter-spacing`, `-transform`, `-color`, `-opacity` | Boxed CMS card eyebrow, falling back to the shared `--eyebrow-*` |
| `--nebula-card-text-size`, `--nebula-card-link-size` | CMS card text and link size |
| `--nebula-card-hover-border-color`, `--nebula-card-hover-bg`, `--nebula-card-stretched-padding`, `--nebula-card-stretched-title-size` | A CMS card with `nebula-card--stretched` in its CSS classes |

</details>

The newsletter band also takes the flag `"newsletter-band": "centered"`, which stacks eyebrow, heading, text and form in one centred column. Its button label and email placeholder are store settings (Newsletter Band group), not tokens.

Arrow tokens take a glyph token, because the token sanitiser strips quotes: `"--link-arrow": "var(--arrow-diagonal)"` (↗) or `"var(--arrow-forward)"` (→). Both glyphs carry empty alt text, so screen readers skip them.

`nebula-card--stretched` is a class an author puts on a card, not a token: the card link then covers the whole card, and a boxed card takes the hover border and background. `font-heading` is a utility for any element that should use `--font-heading`.
