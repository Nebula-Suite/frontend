---
title: Security & CSP
description: "The Nebula Storefront's Content Security Policy, a strict, eval-free script-src with FPC-safe inline-script hashing, a split style policy, and a pragmatic, documented stance on inline styles."
template: concept
edition: free
related:
  - /storefront/developer/operations/bfcache/
  - /storefront/developer/extending/from-a-module/
  - /admin/developer/operations/csp/
---

Nebula Storefront runs the storefront under a **strict, enforced Content Security Policy**. The design goal is pragmatic: put the strong controls where script actually executes, and don't over-enforce the places that can't run script.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-policy">The policy</a></h3>
<p class="card-body">What the header allows.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#inline-scripts-survive-full-page-cache">Inline scripts and cache</a></h3>
<p class="card-body">Nonces under full page cache.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#why-inline-styles-stay-allowed">Inline styles</a></h3>
<p class="card-body">Why they stay allowed.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#keeping-new-code-compliant">Keeping code compliant</a></h3>
<p class="card-body">Rules for new code.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#header-size-behind-varnish">Header size</a></h3>
<p class="card-body">Varnish header limits.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#esi-fragments">ESI fragments</a></h3>
<p class="card-body">Policy on fragments.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#deliberately-out-of-scope">Out of scope</a></h3>
<p class="card-body">What is left alone.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## The policy

The storefront CSP is in **enforce** mode (not report-only). The parts Nebula Storefront owns:

- **`script-src 'self'`**, no `'unsafe-inline'`, no `'unsafe-eval'`. This is the high-value XSS control.
- **`style-src`**, hashed; `'unsafe-inline'` is dropped for stylesheet elements.
- **`style-src-attr 'unsafe-inline'`**, kept deliberately (see below).
- **`object-src 'none'`**, blocks `<object>`/`<embed>`/`<applet>`, an injection/exfiltration surface the theme never uses.

The rest of the served header (the many payment/analytics allowlists on `script-src`, `frame-src`, `connect-src`, `font-src`, `img-src`) comes from Magento's defaults and the enabled integrations, not from Nebula Storefront.

## Inline scripts survive full-page cache

The theme needs a few trusted inline scripts (small JSON data islands, the no-flash colour-mode setter). A CSP nonce would be regenerated per request and so would **break under full-page cache / Varnish**, where the cached HTML outlives the nonce.

Instead, inline scripts are allowed via **sha256 content hashes** registered through Magento's `DynamicCollector` path. A hash is stable for a given script body, so a cached page keeps matching its allowance. The same mechanism is reused to hash the skin token `<style>` block.

## Why inline styles stay allowed

`style-src-attr 'unsafe-inline'` is a **deliberate, documented decision**, not a defect to eliminate. Inline `style="…"` attributes cannot execute script, and CSS custom properties are how the theme themes components at runtime, swatch colours, star-rating widths, and the `--var` tuning that carries responsive and brand values from PHP into the page. The auditor treats an inline `style=""` as **advisory**, not a failure.

The rule of thumb: keep `script-src` fully strict; accept inline styles as a low-risk, high-value allowance.

## Keeping new code compliant

Interactivity is written for the **CSP-safe Alpine build** (`@alpinejs/csp`): every directive expression is a single, eval-free statement. A CSP audit command,

```
bin/magento nebula:storefront:csp-audit --strict
```

flags the script-side violations that matter (inline `x-data`, `x-html`, unhashed inline `<script>`, or Alpine bound to a `<script>`/`<iframe>`) while leaving inline styles advisory. The committed Playwright suite is the runtime backstop: it asserts the critical pages boot Alpine with zero `script-src` violations, so a regression fails in a real browser.

The audit is a **manual tool**, not a CI job. It is a Magento console command, so it needs a Magento install with the packages enabled, and CI has no Magento install by design. It also ignores the `inline-style-tag` and `dynamic-style-attr` findings, even with `--strict`, so it does not catch a new raw `<style>` element. Run it from a shop root before opening a PR that touches `.phtml` files:

```
bin/magento nebula:storefront:csp-audit --strict
```

A non-zero exit code means at least one script-side finding. Pass a path to audit a single directory and `--by-file` to group the report by file.

## Header size behind Varnish

Every hashed inline `<style>` or `<script>` adds about 54 bytes to the `Content-Security-Policy` header, and every block adds about 18 bytes to `X-Magento-Tags`. A page that embeds roughly 38 distinct authored CSS trees (for example many CMS blocks) pushes the backend response past Varnish's default `http_resp_hdr_len` of 8192 bytes. The failure is a 503 from Varnish, not a CSP error. Raise `http_resp_hdr_len` (Magento's Varnish documentation uses 65536) on any shop that serves such pages. The nginx sample `fastcgi_buffer_size 32k` leaves room for roughly 380 blocks.

## ESI fragments

The full page cache and the `block_html` cache both replay their hashes, so a cache hit keeps the same `Content-Security-Policy` header as a miss. An ESI fragment (a block with a `ttl`) is different. A browser applies only the CSP header of the parent response, and the hashes of the fragment's own response never reach it. Nothing in Nebula renders a `ttl` block with an inline `<style>` or `<script>` today. If one is ever added, its hash must be registered on the parent page, or the element is blocked.

## Deliberately out of scope

Two further hardenings were evaluated and consciously left out of scope, because they are **store-wide** decisions rather than theme changes and would need per-payment-method verification:

- **Dropping `data:` from `img-src`.** The theme itself uses zero `data:` images, but the served value is injected by Magento's defaults and the payment/analytics integrations. Magento's CSP collectors merge additively, so `data:` can't be removed by adding a policy the way `object-src` was added, it would need a plugin that rewrites the merged policy, plus a checkout/payment verification pass (payment SDKs commonly render `data:` images).
- **Tightening `default-src`.** Lower-risk, since `script-src`/`style-src` are already explicit and strict, but it hits the same additive-merge obstacle and is a store-wide fallback.

Both are recorded as optional future hardening, revisit only if a store's threat model demands maximal lockdown.
