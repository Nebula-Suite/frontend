---
title: Back/forward cache
description: "How Nebula Storefront lets storefront pages into the browser's back/forward cache, which pages stay out, and what a restore refreshes."
template: concept
edition: free
related:
  - /storefront/developer/operations/security-csp/
  - /guides/back-forward-cache-developer/
  - /admin/developer/operations/bfcache/
---

The back/forward cache (bfcache) keeps a whole page in memory when the shopper leaves it, so Back and Forward show it instantly. A page sent with `Cache-Control: no-store` is never kept.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-header-rule">The header rule</a></h3>
<p class="card-body">The response header that allows restore.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#with-varnish">With Varnish</a></h3>
<p class="card-body">What changes behind Varnish.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#what-a-restore-refreshes">What a restore refreshes</a></h3>
<p class="card-body">State refreshed on restore.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#checking-a-store">Checking a store</a></h3>
<p class="card-body">Verify the rule works.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## The header rule

Magento's built-in full page cache calls `setNoCacheHeaders()` on every page it stores, and core answers with `no-store`. Nebula Storefront adds a plugin on `Magento\Framework\App\Response\Http::setNoCacheHeaders` (`Nebula\StorefrontCore\Plugin\Response\BfcacheHeaders`):

| Page | Before `setNoCacheHeaders()` | Sent |
| --- | --- | --- |
| Home, category, product, CMS | `public, max-age=N, s-maxage=N` | `no-cache, must-revalidate, max-age=0` |
| Cart, checkout, customer account | no public `s-maxage` | `no-store, no-cache, must-revalidate, max-age=0` |

`no-cache` still makes the browser revalidate a normal navigation, so only Back and Forward use the kept copy. The rule applies on a cache miss, and the stored entry carries the header to every hit.

It only acts when all of these hold:

- the store view renders Nebula Storefront or a theme that inherits from it;
- `nebula_storefront/performance/bfcache` is on (the default; Stores, Configuration, Nebula, Nebula Storefront, Performance, Back/Forward Cache);
- core just set `no-store` on a page that had a public `s-maxage`, or on a page the full page cache served.

On a hit no action runs, so core reads a signed-in customer's `X-Magento-Vary` cookie as a mismatch and calls `setNoCacheHeaders()` on the stored response, which no longer has a public `s-maxage`. `Nebula\StorefrontCore\Plugin\PageCache\MarkCacheHit` marks a response `Kernel::load()` returned, and the plugin treats it as storable. The hit was stored under the request's own vary cookie, so this is safe.

The last condition is the self disable. Once a Magento release carries the fix, core no longer sends `no-store` on those pages and the plugin has nothing to change. See [With Varnish](#with-varnish).

## With Varnish

With Varnish as the full page cache, the plugin does nothing: Magento's built in cache never calls `setNoCacheHeaders()`, so the header comes from the VCL, not from Nebula Storefront, and the `nebula_storefront/performance/bfcache` switch does not change it. (The switch still governs the restore script in the theme.)

The header is set in `vcl_deliver` of the VCL Magento generates (`Cache-Control` rewrite for every response that is not `private` and not under `/media/` or `/static/`):

| Page in Varnish | `Cache-Control` the browser gets | Back/forward cache |
| --- | --- | --- |
| Cacheable (HIT or MISS) | `no-cache, must-revalidate, max-age=0` | Allowed |
| Uncacheable (`obj.uncacheable`: pass, hit for pass for 2 minutes, status other than 200 and 404) | `no-store, no-cache, must-revalidate, max-age=0` | Blocked |
| Already `private` (cart, checkout, account) | Unchanged from Magento | Blocked |

A page that Varnish cannot cache therefore stays out of the back/forward cache, which is the wanted split. A custom `vcl_deliver` that forces `no-store` on every response, or drops the `obj.uncacheable` condition, undoes the fix. Keep that block when you edit the VCL.

Checked on the demo server (stock VCL from nebula-server): home and a product page were HIT with `no-cache, must-revalidate, max-age=0` and were restored by Back in Chromium; cart and login were UNCACHEABLE with `no-store`, and so was a 404, although the VCL treats a 404 as cacheable. Why Magento's 404 answer ends up uncacheable (a `private` or `no-cache` header from the backend turns it into hit for pass) was not verified. Not verified: a local `varnishd` run, a separate MISS capture, and visitors with a Magento Vary cookie (logged in or segmented).

## What a restore refreshes

A restored page resumes with the JavaScript state it had when the shopper left. `web/ts/bfcache.ts` in the theme listens for `pageshow` with `persisted` and then:

1. reloads the page when the shopper logged in or out since it was rendered;
2. otherwise repaints the header sections (cart count, customer name), refetching them when stale or invalidated;
3. re-syncs the form key;
4. closes open dialogs, popovers and header disclosures. A dialog opened through `x-htmldialog` (MSRP popup, shipment tracking, order cancellation) is closed by a synthetic `cancel` event, so its Alpine `open` flag resets and the next click opens it again. Disclosures outside the header, such as the filter sections, stay as the shopper left them;
5. dispatches `nft-bfcache-restore` on `window`, so components (toasts, menus) and modules with their own private data refresh themselves.

A module that shows private data on a cacheable page listens for `nft-bfcache-restore`.

Luma and Hyvä store views keep `no-store`, since they lack this reset.

## Checking a store

`bin/magento nebula:bfcache:check` (Nebula admin) requests home, a category, a product and the cart, and exits 0 when the counted pages are eligible. In Chrome DevTools, Application, Back/forward cache tests the current page.

The command reads the headers of the store's web base URL, so it sees Varnish's rewrite only when that URL goes through Varnish. Run on the server against the origin port it reports the origin headers and misses the VCL. The Varnish case of the check was not verified by running it.

## Credit

The header rule and the list of state to reset come from [magento/magento2#40750](https://github.com/magento/magento2/pull/40750) and GrimLink's [magento-patch-bfcache](https://github.com/GrimLink/magento-patch-bfcache), which packages it as core patches. Nebula Storefront rebuilds it as a plugin so no core file is patched.
