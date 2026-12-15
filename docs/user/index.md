---
title: Storefront for merchants
description: "What Nebula Storefront delivers for a merchant, and where it is intentionally limited."
edition: free
related:
  - /first-hour/
  - /storefront/user/storefront/configure/
  - /storefront/user/storefront/shopper-tour/
  - /storefront/user/storefront/accessibility/
  - /known-limitations/
---

This works like normal Magento. Everything not listed here is unchanged.

See **[Configure the storefront](/storefront/user/storefront/configure/)** for the admin settings, and
**[Roll out per store](/storefront/user/storefront/rollout/)** for giving different store views their own look.
New to the storefront? Start with **[A tour of what shoppers see](/storefront/user/storefront/shopper-tour/)**, then see **[Choosing a skin](/storefront/user/storefront/choose-a-skin/)** and **[Mobile checkout](/storefront/user/storefront/mobile-checkout/)**.

## What you get

Nebula Storefront is a modern, fast, no-legacy storefront for Magento 2. Out of the box it
covers the surfaces a store needs day to day:

- Theme shell, header, menu, footer and store messages.
- Catalog, category listing pages and product detail pages.
- Category presentation, configuration, banners and product cards.
- Cart and mini cart, plus customer account surfaces.
- Search, swatches, product galleries and configurable products.
- Admin-switchable design **variants** for selected header, menu and footer styles.

## What is intentionally limited

- **Checkout** is a native, standalone checkout (Nebula_Checkout). It is independent
  of the storefront theme, but picks up the active skin's colours, shape and font. Skin component
  variants do not apply to it.
- Some advanced behaviors depend on your exact store configuration and catalog
  (for example, sample-data-driven demos).

## Choosing a look

Nebula Storefront ships a framework-neutral token + skin system: the storefront's colors,
geometry and typography come from design tokens, and a **skin** swaps those token
values without changing any markup. A merchant can pick a skin, and, for selected
regions, a structural **variant**, from the Magento admin, per store view and with no
rebuild. See [Configure the storefront](/storefront/user/storefront/configure/) and [Roll out per store](/storefront/user/storefront/rollout/).
