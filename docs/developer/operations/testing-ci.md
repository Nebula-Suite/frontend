---
title: Testing & CI
description: "How the Nebula Storefront theme enforces quality, a live-storefront Playwright smoke suite, a cross-skin parity suite, Magento-aware PHPStan, TypeScript typecheck, a CSP audit, and the monorepo's CI gates."
template: reference
edition: free
related:
  - /storefront/developer/operations/test-pitfalls/
  - /storefront/developer/operations/phpstan/
  - /storefront/developer/architecture/build-assets/
---

Nebula Storefront enforces quality with runnable gates that live inside the packages they protect. Each check is committed to source and runnable on its own. Together they defend the things Nebula Storefront most needs to keep true: the storefront boots under a strict Content Security Policy, the PHP stays typed, and every skin renders the same storefront.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#which-of-these-repeat-and-which-do-not">Which of these repeat, and which do not</a></h3>
<p class="card-body">Only the smoke suite runs unattended.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#where-to-go-next">Where to go next</a></h3>
<p class="card-body">Links to the dedicated test pages.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#playwright-smoke-suite-the-csp-regression-gate">Playwright smoke suite (the CSP-regression gate)</a></h3>
<p class="card-body">Live storefront run, gated on a store.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#skin-tokens-suite">Skin tokens suite</a></h3>
<p class="card-body">Does a skin only change token values.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#nebula-content-suite">Nebula content suite</a></h3>
<p class="card-body">Every CMS component seeded and asserted.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#typescript-and-csp-audit">TypeScript and CSP audit</a></h3>
<p class="card-body">Typecheck and the CSP gate.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#cross-stack-github-actions">Cross-stack GitHub Actions</a></h3>
<p class="card-body">One workflow set at the repo root.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#still-pending-honest-status">Still pending (honest status)</a></h3>
<p class="card-body">What is not yet automated.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Which of these repeat, and which do not

**Only the smoke suite runs unattended**, on the nightly `E2E smoke` workflow, and only against a store the `STOREFRONT_BASE_URL` secret names. With no store configured it skips rather than fails.

Everything else below is **run by a person, deliberately**, when they are investigating something:

| Suite | Command | Repeats? |
| --- | --- | --- |
| Playwright smoke | `npm test` | nightly, store permitting |
| Skin tokens, Nebula content, Nebula menu | `npm run test:skins`, `test:nebula`, `test:nebula-menu` | only on a dispatch that passes `magento_root`, because they switch store configuration; CI runs the whole config unfiltered |
| WCAG 2.2 AA sweep | `npm run test:a11y` | **no** |
| Lighthouse LCP/CLS budgets | `npm run perf:budget` | **no** |

This is stated rather than left implicit because a suite that exists reads as coverage. **No claim about this storefront's accessibility or its performance budgets should cite a run that did not happen**, and until somebody runs those two, none has.

The PHP and TypeScript gates in `ci.yml` run on every push and are unaffected by any of this: no browser is involved in CI except the nightly smoke job.

</section>

<section class="panel">

## Where to go next

- [PHPStan static analysis](/storefront/developer/operations/phpstan/): level 6, zero baseline, reading an always false verdict.
- [Test pitfalls](/storefront/developer/operations/test-pitfalls/): console cleanliness on editable content, and declared against executed tests.

</section>

<section class="panel">

## Playwright smoke suite (the CSP-regression gate)

- A committed `@playwright/test` suite in the theme package (`magento2-theme-storefront/web/`) drives the **live storefront** rather than a mock.
- It loads the critical pages, home, PDP, and search, waits for a real Alpine `[x-data]` init (polled, not a fixed sleep), and asserts each page boots the CSP-safe Alpine runtime with **zero script-src CSP violations** and **zero uncaught page errors**.
- The strict, eval-free `script-src` is the assertion that bites; `style-src` stays advisory, matching the CSP model. Because a real browser proves the script policy holds, this suite *is* the effective CSP-regression gate, enforcing in-browser beats grepping config, so no separate config check exists.
- Fixtures install a `securitypolicyviolation` collector before first paint and expose page state (Alpine presence/version, `[x-data]` counts, remaining `[x-cloak]`, the script-src subset).
- `baseURL` defaults to the local store and is overridable via `STOREFRONT_BASE_URL`; the config ignores HTTPS errors for a self-signed dev cert and can reuse a cached Chrome-for-Testing binary.

**Scope today.** Smoke only (home / PDP / search). Deeper flows, add-to-cart / minicart, native place-order, multishipping, auth reconciliation, compare / recently-viewed, reCAPTCHA, are planned follow-ups layered on the same fixtures.

</section>

<section class="panel">

## Skin tokens suite

A skin is a set of token values on top of the theme's one stylesheet, so this suite asks one question: does
switching skins change the tokens and the components that read them? `npm run test:skins` loads a product page
on the `default` skin, switches to `midnight` through `bin/magento` (the skin is baked into the page cache, so
it cannot be toggled any other way), and asserts that `--color-primary`, the primary button background and its
radius all take midnight's values. An admin primary color outranks any skin, so on a store that sets one the
suite expects that color instead. It restores the shipped default afterwards.

The browser suite needs a live store.

</section>

<section class="panel">

## Nebula content suite

`npm run test:nebula` seeds **every registered Nebula CMS component** onto a category and asserts, on the default
skin, that every class they emit is styled, that the banner height settings each do something, and that
Nebula text meets **WCAG AA in dark mode**. It exists because `magento2-storefront-pro` (Nebula Pro) ships the CSS those components depend
on, and none of the gates above renders that vocabulary.

Components are seeded with **empty data bags** on purpose. Nebula applies component defaults in its *editor*,
not in the renderer, so seeded content, imports and integrations all arrive without them, the state that
produced a real 500 in the `banner` component. Realistic fixtures would miss it.

</section>

<section class="panel">

## TypeScript and CSP audit

- The theme's TypeScript bundles are gated by a **`tsc --noEmit`** typecheck, run as `npm run typecheck` in the theme's `web/` directory.
- A CSP audit command (`nebula:storefront:csp-audit --strict`) helps keep new code compliant. It is a manual tool that needs a Magento install, so it does not run in CI (see [Security & CSP](/storefront/developer/operations/security-csp/)). It never fails on style findings, consistent with the strict-script / advisory-style CSP model.

</section>

<section class="panel">

## Cross-stack GitHub Actions

All the packages are developed in one repository (`Nebula-Suite/frontend`, every package under `src/`), so
there is **one workflow set at the root** rather than CI per package. That is not just tidier, it is what made the PHPStan gate possible at all (see below).

Every job below runs on push and pull request, needs no secrets, and installs no Magento.

- **`phpstan (all packages)`**, installs the root Composer dev harness, which resolves every package through
  path repositories, then runs `composer analyse`. **This gate could not exist before the monorepo:**
  `magento2-storefront-core`'s CI had been deliberately removed because its private, untagged siblings could not be
  resolved in standalone CI without a token or publishing. With every package present locally, that wall is
  simply gone.
- **`checkout, zero-dependency guardrail`**, validates the checkout's manifest, asserts no `nebula/*` or `siteation/*`
  appears in its `require`, and then installs it in a temp directory **with no path repositories and no
  siblings present**. If someone adds a dependency that only resolves inside the monorepo, this is what
  fails. Living in a monorepo makes that promise easy to erode by accident, so it is enforced mechanically
  rather than by convention.
- **`theme build + typecheck`**, in the theme package: `npm ci` → `vite build` → `tsc --noEmit`, plus
  lint, unit tests, the committed `dist/` check and the CMS JIT parity check.

  The install is `npm ci` **in the package**, never a workspace install, hoisting resolves the theme against
  another package's Vite and silently changes the shipped bundle.
- **`e2e`** (`e2e.yml`), `workflow_dispatch` and a nightly schedule: `npm ci` → install Chromium →
  Playwright. It requires a reachable store (`STOREFRONT_BASE_URL` or a `base_url` input) and hard-fails early if
  unset, so it never runs red on push. It uploads the Playwright report.
- **`standalone-packages`** and **`cookie-consent-js`**, for the packages that joined at the consolidation
  (cookie consent, SEO, reviews, the product label bridge): strict manifest validation and registration lint
  for each, the rootless unit harness each of the first three keeps in its own `dev-tools/unit`, cookie
  consent's PHPStan, and its Vitest, typecheck and committed `module.js` check. **`seo-magento-root`** runs
  the SEO tests and Playwright specs that need a shop, on a disposable Magento install.
- **`split`** (`split.yml`), publishes each package listed in `dev-tools/splits.json` to its read-only
  mirror on push to `main`, and tags them on `v*`. It verifies the published tree against the source before pushing anything, and never force-pushes.

</section>

<section class="panel">

## Still pending (honest status)

- The live storefront e2e run is **gated on a reachable store**. `e2e.yml` and its nightly schedule stay
  dormant until one exists; the workflow itself is finished.
- Deeper e2e flows beyond the smoke set and the cross-skin parity suite are still to be added:
  add-to-cart/minicart, native place-order, multishipping, auth reconciliation, compare/recently-viewed and
  reCAPTCHA-gated forms.
- ~~PHPStan currently analyses `magento2-storefront-core` and `magento2-csp-utilities`.~~ **Done 2026-08-12.** All
  five PHP packages are now analysed at level 6 with a zero baseline: `nft-core`, `csp-utilities`,
  `layout-strip`, `checkout` and `checkout-storeinfo`. (`checkout-skin-shopify` and the theme package
  contain nothing but `registration.php`, so there is nothing to analyse.)

</section>
