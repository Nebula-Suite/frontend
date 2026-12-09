# Nebula Storefront theme e2e (Playwright)

Smoke suite that drives the **live storefront** and asserts the WS1/WS2 control:
the critical pages boot the Alpine (CSP build) runtime with a strict, eval-free
`script-src`, **zero script-src CSP violations** and **zero uncaught page errors**.

## Run

```bash
# Local (Valet, self-signed cert): reuse a cached Chrome-for-Testing binary
export CHROME="$HOME/Library/Caches/ms-playwright/chromium-1208/chrome-mac-arm64/Google Chrome for Testing.app/Contents/MacOS/Google Chrome for Testing"
npm test                      # runs against https://shop.test
STOREFRONT_BASE_URL=https://other.test npm test
npm run test:ui               # interactive UI mode
```

- **`CHROME`**: path to a Chrome/Chromium binary. Set it to skip `npx playwright
  install`; unset it in CI to use Playwright's bundled browser.
- **`STOREFRONT_BASE_URL`**: target store (default `https://shop.test`).
- Self-signed certs are handled via `ignoreHTTPSErrors` + `--ignore-certificate-errors`.

## bfcache

`bfcache.spec.ts` opens each panel, leaves, goes Back and expects it closed and reopenable. It
needs a full Chrome for Testing in `CHROME` (the bundled headless shell never uses the
back/forward cache) and a store with products matching `bag`. `STOREFRONT_BFCACHE_CATEGORY` names a
category with filters for the phone drawer case; the MSRP case skips on a store without MSRP prices.

## Layout

- `fixtures.ts`: extends `page` with a `securitypolicyviolation` collector (installed
  before first paint), a `pageErrors` fixture, and `readStorefrontState(page)`.
- `smoke.spec.ts`: home / PDP / search boot checks.
- `bfcache-signed-in.spec.ts`: a signed-in page cache HIT is restored by Back. Needs `CHROME`, a store in production mode with the full page cache on, and `STOREFRONT_CUSTOMER_EMAIL` plus `STOREFRONT_CUSTOMER_PASSWORD` of an existing customer.
- `bfcache-search.spec.ts`: desktop search results closed after Back. Needs `CHROME` (the
  bundled headless shell never uses the back/forward cache), products matching `bag`, and a
  store in production mode with the full page cache on, since developer mode keeps every page
  out of the cache.

Deeper flows (add-to-cart/minicart, native place-order, multishipping A to D, auth +
`reconcileAuth`, compare/recently-viewed, reCAPTCHA) are follow-up WS3 phases built on
the same fixture.
