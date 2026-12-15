---
title: Accessibility statement
description: "What is measured, what conforms, what is excluded, and where the gaps are."
template: concept
edition: free
related:
  - /storefront/user/storefront/configure/
  - /storefront/user/storefront/rollout/
---

This statement is generated from measurement, not aspiration: every claim below is
backed by an automated audit that runs against a live storefront and fails the release
gates when it regresses.

**Audit date: 2026-09-11.** This page describes the storefront as measured on that date
and is republished with each audit, so the date above is exactly how stale these claims
are. First published 2026-09-11, the day the audit first passed.

## Where to start

Pick the card for what you want to know.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#conformance-target-and-status">Conformance target and status</a></h3>
<p class="card-body">WCAG 2.2 AA, partially conformant.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-is-measured-continuously">What is measured</a></h3>
<p class="card-body">The automated checks behind every claim.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-is-not-covered">What is not covered</a></h3>
<p class="card-body">Authored content, screen readers, account pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#feedback">Feedback</a></h3>
<p class="card-body">Where to report a defect.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Conformance target and status

Nebula Storefront targets **WCAG 2.2 level AA**. Status: **partially conformant**:
the automated audit passes with zero serious or critical violations on every audited
page type, in both colour modes, but automated auditing cannot cover everything (see
*What is not covered*).

</section>

<section class="panel">

## What is measured, continuously

* **axe-core WCAG 2.2 AA sweep** over nine page types (home, category listing, search,
  product, cart, login, registration, contact, CMS content), each audited **twice: in
  light and in dark mode**, because the dark palette is its own contrast surface. The
  gate is zero serious or critical violations; anything below that severity is reported
  and tracked rather than shipped silently.
* **Keyboard traversal** on home, listing and product pages: no keyboard traps, and no
  focus landing on invisible elements.
* Fundamentals verified across the swept pages: a `lang` attribute, exactly one `h1`
  per page, no images without `alt`, no unlabelled form controls, no unnamed buttons.
* **Colour tokens are contrast-checked in both modes.** Where the audit found a status
  colour failing in dark mode, the token itself was fixed (`--color-error` now carries
  a dark-aware pair), so every consumer inherits the repair.

![A product page, one of the audited page types, in light and dark mode](../images/storefront/product-light.png)
![A product page, one of the audited page types, in light and dark mode](../images/storefront/product-dark.png)

</section>

<section class="panel">

## What is not covered

* **Authored content.** Merchant-authored CMS content (category hero regions, landing
  pages built from CMS components) is the content author's responsibility and is
  excluded from the automated gate. The audit reports its findings, and defects in the
  CMS components' own markup are routed to those modules' issue trackers.
* **A screen-reader pass.** The automated sweep asserts names, roles and labels, but a
  human assistive-technology pass has not yet been performed. Until it has, this
  statement claims partial conformance and nothing stronger.
* **Signed-in account pages** are not yet in the swept set.

</section>

<section class="panel">

## Feedback

Accessibility defects are treated as bugs, not enhancement requests. Report them on the
theme's issue tracker; a violation at serious or critical severity fails the gates and
blocks release until fixed.

</section>

