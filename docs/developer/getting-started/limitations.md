---
title: Known limitations
description: "What this release deliberately does not do, and what is unverified, stated plainly so you can decide whether the stack fits your project."
template: reference
edition: free
related:
  - /storefront/developer/getting-started/installation/
  - /storefront/developer/getting-started/troubleshooting/
  - /storefront/developer/architecture/current-state/
---

Everything on this page is known, tracked, and stated deliberately. If something matters to your project,
it is better to find it here than after installing.

## Where to start

Pick the card for what you want to do.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#not-built">Not built</a></h3>
<p class="card-body">Features designed but not built.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#stock-element-ids-are-not-preserved">Stock element ids are not preserved</a></h3>
<p class="card-body">Why stock ids like send2 are gone.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#unverified">Unverified</a></h3>
<p class="card-body">One integration never tried live.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#deliberate-scope">Deliberate scope</a></h3>
<p class="card-body">Choices that surprise people.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#form-action-permits-any-origin-and-it-is-not-ours"><code>form-action</code> permits any origin, and it is not ours</a></h3>
<p class="card-body">Braintree opens form-action to any origin.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#migrating-a-pagebuilder-store">Migrating a PageBuilder store</a></h3>
<p class="card-body">Convert PageBuilder content first.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#licensing">Licensing</a></h3>
<p class="card-body">Free is OSL and AFL, Pro is proprietary.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Not built

- **Just-in-time compilation of utility classes authored inside CMS content.** Designed, not implemented. If
  a content editor types a utility class into a CMS block, it will not be compiled into the stylesheet.
  Authored content *is* styled, see the prose layer in [Theming](/storefront/developer/architecture/theming/), this limitation is
  only about ad-hoc utility classes. **Scheduled for 1.1.**
- **Styling for Nebula CMS component classes.** If you run the Nebula CMS modules alongside this
  theme, the classes a Nebula component emits reach the stylesheet only when the theme's own templates
  happen to use the same utility. Classes that are Nebula's alone do not compile, on any skin. In
  practice: a component renders with correct structure and content but can be missing spacing or alignment
  that its defaults ask for, a Nebula divider, for example, draws its line but carries no vertical margin.
  The same applies to a Nebula category hero. Nothing is broken or unreachable, and every skin behaves the same
  way. **Scheduled for 1.1, where the Pro tier ships the stylesheet that covers it.** The plain category image
  banner is unaffected and is styled in the core theme today.

  On a **category** surface that stylesheet is not merely the better route, it is the only one that has ever
  worked: the paths that render Nebula content there never ask the authored-CSS compiler at all, so classes
  typed into that content reach no compiler on any tier. That is a gap in the Nebula packages rather than in
  this theme, and it is recorded separately.
- **An extension API for the theme's *own* Alpine components.** A module can register components of its own
 , see [Extending from a module](/storefront/developer/extending/from-a-module/), but it cannot extend or replace one the theme
  ships without patching theme source.
- **A Luma renderer for the Nebula Menu Manager.** The module renders on Hyvä, and on Nebula Storefront since 2026-08-20.
  It has no Luma path at all: no `default.xml`, and nothing plugs `Magento\Theme\Block\Html\Topmenu`, so on
  a Luma storefront the stock category menu is what shows. Measured across all five repositories, not assumed.
- **The Tailwind scan is internal to the theme, not an extension point.** Classes a module writes in its own
  templates are never scanned, and there is no supported way to make them compile: the scan runs at build time
  and needs Node, which a production install does not have. A module styles itself with a plain stylesheet
  instead, see [Extending from a module](/storefront/developer/extending/from-a-module/), which has no such gap. The failure mode
  matters more than the rule: utilities in a module template compile nowhere and the page renders with all its
  content and no layout, with nothing logged.

Third-party module authors should also know that this theme strips module frontend layout XML by default and
re-adds only what it needs, so a module shipping its own **blocks or containers** must re-add them through a
theme-level override. The theme already carries such an override for the Nebula CMS editor preview, which is
the pattern to copy. A module's **stylesheet** no longer needs any of that: ship
`view/frontend/web/css/module.css` and the theme links it.

</section>

<section class="panel">

## Stock element ids are not preserved

Templates this theme owns are rebuilt rather than restyled, and **Magento's stock element ids were never
carried across**. The sign-in form is the confirmed case: stock
`Magento_Customer/templates/form/login.phtml` renders its submit as `<button … id="send2">`, and this theme
renders the same control through its shared button partial, which has **no `id` parameter at all**.

**This is not a regression, and it never was.** `git log --all -S"send2"` across the whole repository history
returns nothing but the commit that added this page. The string has never appeared in any template here, so
no change dropped it and no date can be attached to it, the theme simply never emitted it.

No Magento **core JavaScript** depends on that id, checked, so nothing in the platform breaks. What does
break is anything outside it that targets stock markup: extensions with their own login-form JS, and test
suites written against the stock DOM. Seventeen Playwright tests in a neighbouring package fail on exactly
this, each waiting 60s for `#send2` while a perfectly good *"Sign In"* button renders beside them.

**Neither side is obviously wrong**, which is why this is recorded rather than fixed:

* Restoring the id costs almost nothing, an optional `id` on the button partial, passed from the login
  template, and buys compatibility with everything that assumes the stock DOM.
* Targeting `#send2` is itself asserting on markup another package owns. An accessible-name selector
  (*a button that submits the sign-in form*) is a contract; an id chosen by the platform in 2015 is not.

The general form is the one worth carrying: **a test should not assert on markup owned by another package
unless that markup is a contract.** This is the same shape as the console-assertion trap in
[Testing & CI](/storefront/developer/operations/testing-ci/), in both, a repository fails because of a legitimate change made
somewhere else, and the failure is invisible from the side that caused it.

</section>

<section class="panel">

## Unverified

- **The Mollie payment redirect resolver ships but has never been exercised against a live account.** The
  code is in place and self-suppresses when Mollie is absent, so it cannot break a store that does not use
  it, but do not assume it works until you have tested it in your own environment.
- **Magento compatibility is claimed only for 2.4.9.** The packages' Composer constraints are bound to the
  2.4.9 module versions, and no other Magento release has been tested.
- **Deeper checkout and account flows are not covered by automated tests.** The committed suites cover
  storefront smoke and cross-skin parity. Add-to-cart, place-order, multishipping and auth flows have been
  verified by hand, not by a suite that runs on every change.

</section>

<section class="panel">

## Deliberate scope

These are choices, not gaps, but they surprise people:

- **The checkout is not the showcase surface.** It is a working, standalone, theme-agnostic checkout, and it
  is deliberately independent of the storefront theme, but the storefront is where the stack's design work
  went.
- **Some advanced behaviour depends on store configuration and catalogue data.** Swatch rendering, tier
  pricing, MSI stock messaging and similar surfaces need the relevant Magento features configured.
- **74 of 89 tracked module-parity items are complete.** The remaining 15 are blocked on external
  dependencies or are out of scope for this release.

</section>

<section class="panel">

## `form-action` permits any origin, and it is not ours

A bundled payment module, `paypal/module-braintree-core`, declares a bare `*` host on `form-action`
in its own `csp_whitelist.xml`. That directive is what stops a form posting to an origin you did not
choose, so on any install with Braintree enabled, it stops nothing.

Nebula Storefront enforces its policy rather than reporting it, which is a deliberate and documented choice with a
real cost attached. **That enforcement does not extend to `form-action`**, and the gap is worth
knowing before anyone repeats the posture claim.

It is left in place rather than removed, because the same file names thirteen hosts beside the
wildcard and they are issuing banks' 3-D Secure endpoints. That list cannot be complete: the ACS
host belongs to the cardholder's bank, not to the merchant's gateway, so removing the wildcard would
plausibly decline 3-D Secure for anyone banking outside those thirteen. It would fail as a declined
payment that looks like the shopper's own bank refusing, with nothing naming CSP anywhere.

The same module's `frame-src` wildcard **is** removed on a Nebula Storefront shop, because its eight
companions there are all merchant-side and enumerable.

</section>

<section class="panel">

## Migrating a PageBuilder store

**Existing PageBuilder content renders unstyled under Nebula Storefront, and converting it is a prerequisite rather than
a nice-to-have.** The content arrives, every element is present, and none of it is laid out. It reads as a
broken theme rather than as content that needs migrating, which is why it is stated here.

There are two independent causes, and fixing either one alone still leaves the content unstyled.

1. **PageBuilder writes its per-page layout as an inline `<style>` element inside the stored content.** Nebula Storefront
   ships `style-src` in enforce mode admitting one registered hash, so that element is dropped by the
   browser. The markup survives and the CSS does not exist. No hash can be pre-registered for it either:
   PageBuilder keys its rules on a `data-pb-style` attribute whose value is generated fresh at every save,
   so the stylesheet's bytes differ every time.
2. **PageBuilder's own frontend CSS never compiles.** It ships 52 LESS files and no CSS. Nebula Storefront builds with
   Vite and Tailwind and compiles no LESS, so even with the inline block allowed the content classes have
   no stylesheet behind them.

Measured on a representative page: 0 of 16 content classes carried any CSS. The same page converted to
Nebula components resolved 68 of 69, because those components emit no inline `<style>` at all and are
styled by a linked stylesheet.

**The route is conversion, not configuration.** Nothing in the theme's settings makes legacy PageBuilder
content render, and relaxing the policy to allow inline styles would only address the first cause.

</section>

<section class="panel">

## Licensing

The Free packages, including `nebula/magento2-layout-strip`, are licensed under the dual OSL 3.0 and AFL 3.0
licenses. The Pro packages stay `proprietary`.

</section>
