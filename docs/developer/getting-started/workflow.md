---
title: Workflow
description: "How to work safely on the Nebula Storefront stack without fighting Magento, change ownership, safe commands, and reading order."
template: concept
edition: free
related:
  - /storefront/developer/getting-started/development-checkout/
  - /storefront/developer/architecture/build-assets/
  - /storefront/developer/operations/testing-ci/
---

How to work on the Nebula Storefront stack day to day: where the code lives, which package owns which kind of change, which Magento commands to run after it, and in what order to read the code.

## When working in a clean Magento install

If the project was installed from Composer VCS packages, the code lives under
`vendor/nebula/`. That is fine for reading and quick evaluation.

If you plan active development, prefer local package checkouts with Composer path
repositories, so package changes are editable and versioned in their own repositories.

## Change ownership

| Change | Edit |
| --- | --- |
| Template, CSS, TypeScript, Alpine or asset | `magento2-theme-storefront` |
| View model, controller, config or layout generation | `magento2-storefront-core` |
| Layout stripping behavior | `magento2-layout-strip` |
| CSP hashing or the CSP audit command | `magento2-csp-utilities` |
| Layered navigation queries, filter URLs or query modifiers | `magento2-find` |
| Anything inside the checkout | `magento2-checkout`, and never give it a `nebula/*` dependency |

## Safe Magento commands

Prefer the smallest command that fits the change:

1. **Cache only**, `bin/magento cache:clean` or `bin/magento cache:flush`
2. **New package install, module registration, or DI graph change**, `bin/magento setup:upgrade`
3. **Theme asset rebuild**, run `npm run build` in the theme `web` directory. From
   the Magento project root: `npm --prefix vendor/nebula/magento2-theme-storefront/web run build`.
   For a first build on a fresh checkout, use `run setup` instead (it installs npm
   dependencies before building).

:::caution
Do not use static content deploy for the normal Nebula Storefront development flow. Rebuild theme
assets instead.
:::

## Reading order for code

When debugging storefront behavior, inspect in this order:

1. Theme layout XML and templates.
2. Matching `magento2-storefront-core` view models or blocks.
3. The theme TypeScript entrypoints and component files.
4. Layout strip behavior if expected blocks disappear too early.

## Good defaults for coding agents

1. Prefer the clean Nebula Storefront architecture over compatibility hacks.
2. Prefer native HTML and CSS first, then vanilla JavaScript, then Alpine when real
   state handling is needed.
3. Preserve soft dependencies. Optional Nebula integrations should not become hard
   runtime requirements unless that is intentional.
