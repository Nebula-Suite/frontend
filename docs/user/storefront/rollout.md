---
title: Roll out per store
description: "Give different store views their own look, assign a skin, brand colour and variants per store view, with no rebuild."
template: task
edition: free
related:
  - /storefront/user/storefront/configure/
  - /storefront/user/storefront/accessibility/
---

Because every Nebula Storefront appearance setting is **store-view scoped**, one Magento installation can present a different look per store view, a different brand, a different skin, different component designs, with no code change and no asset rebuild.

## Before you start

* Access to Stores > Configuration in the admin.
* The Nebula Storefront set as the theme of the store views you want to brand, under Content > Design > Configuration.

<section class="panel">

## The idea

A skin is just a stored configuration value plus the CSS that reads it. Switching it is a configuration change, so the usual Magento **configuration scope** rules apply: set a value at the default scope for everyone, or override it for a specific store view.

</section>

<section class="panel">

## Steps

1. **Create the store view** you want to brand (the standard Magento **Stores → All Stores** flow), if it doesn't exist yet.
2. Go to **Stores → Configuration** and switch the **scope** switcher (top-left) to that store view.
3. Open **Nebula → Nebula Storefront** and set what should differ for this store, for example its **Active Skin**, **Brand Colors**, **Default Color Mode**, or **component variants**. Uncheck *Use Website/Default* on each field you want to override.
4. **Save**. Nebula Storefront invalidates the affected caches, so the store view serves its new look on the next request.

That's it, no `setup:upgrade`, no static-content deploy, no rebuild. The same compiled assets serve every store; only the per-request token values and variant choices differ.

</section>

<section class="panel">

## Good to know

- **Fallback is normal Magento.** A store view that doesn't override a setting inherits the website/default value.
- **The default skin needs no extra assets.** Non-default skins that ship with the theme are already built; you only select them.
- **Brand colour vs skin.** A brand colour is a light touch, it re-tints one palette. A skin is a broader change: geometry, component defaults and layout options, all set as token values on the same stylesheet. You can combine them: pick a skin, then set a brand colour on top.
- **Preview safely.** Because the change is scoped, you can point a not-yet-public store view at a new skin or palette to review it before rolling it out more widely.

</section>

