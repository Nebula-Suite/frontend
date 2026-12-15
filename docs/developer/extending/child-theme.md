---
title: Child theme, skins and variants
description: "Build a child theme of Nebula/Storefront, then add your own skin or component variant as a JSON file, with no build and no deploy."
template: task
edition: free
related:
  - /storefront/developer/extending/bring-your-own-css/
  - /storefront/developer/architecture/theming/
  - /storefront/developer/extending/from-a-module/
---

A child theme is the supported way to change templates, add skins or add variants. Do this in a child theme, not in the Nebula Storefront package, or your work is overwritten on the next update.

## Before you start

* The Nebula Storefront stack, installed as on [Installation](/storefront/developer/getting-started/installation/).
* A place for your theme: `app/design/frontend/<Vendor>/<theme>`, or a Composer package of your own.
* Node 24 or newer, only when you rebuild the theme's assets. A child theme on the parent's prebuilt bundle needs no Node; see [Build your own stylesheet in a child theme](/storefront/developer/extending/bring-your-own-css/#walkthrough-4-build-your-own-stylesheet-in-a-child-theme) for what an own build takes.

## Build a child theme

Two files make a theme.

```php
<?php
// registration.php
declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::THEME,
    'frontend/Acme/Storefront',
    __DIR__
);
```

```xml
<!-- theme.xml -->
<theme xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
       xsi:noNamespaceSchemaLocation="urn:magento:framework:Config/etc/theme.xsd">
    <title>Acme Storefront</title>
    <parent>Nebula/Storefront</parent>
</theme>
```

The parent is the bare theme code, without the `frontend/` prefix. A child of Nebula Storefront qualifies for the layout strip through its parent, so you do not re-declare anything to get the stripped base layout.

The repository ships `src/magento2-theme-storefront-child` as exactly this: a minimal child theme used as the inheritance test fixture, and the template for building one. Copied as is, it serves the parent's prebuilt bundle. It also carries a `web/` build of its own, the starting point when you want your own stylesheet; see [Bring your own CSS](/storefront/developer/extending/bring-your-own-css/#walkthrough-4-build-your-own-stylesheet-in-a-child-theme).

## Add your own skin

1. Create `<your-theme>/Magento_Theme/templates/skins/acme.json`.
2. Give it a unique `key` that matches the filename, and `"default": false`.
3. Put your brand values in `tokens`. Start with `--color-primary` and `--color-on-primary`, then add radii and fonts as needed.
4. Flush the cache. The registry caches manifests until you do.
5. Select it at **Stores > Configuration > Nebula > Nebula Storefront > Skin**.

```sh
bin/magento cache:flush
```

There is no `setup:upgrade`, no Vite build and no static content deploy. The manifest is read at render time and the tokens are written as a `:root` rule in a `<style>` element. The fields are in the [Manifest reference](/storefront/developer/architecture/manifest-reference/).

## Add your own variant

A variant needs two files with the same basename, in the child theme:

```text
<your-theme>/Magento_Theme/templates/variants/header/acme.json
<your-theme>/Magento_Theme/templates/variants/header/acme.phtml
```

The JSON needs at minimum `key`, `type` and `label`. Copy the nearest shipped variant's `.phtml` as your starting point rather than writing one from scratch: it shows which class slots the manifest is expected to fill. Flush the cache and it appears in the admin dropdown for that component type. You do not touch the picker, the source model or any PHP.

## Replace the touch icon

Nebula Storefront renders a default 180px `apple-touch-icon` from `Magento_Theme::partials/touch-icon.phtml`. To change the image, put your own `Magento_Theme/web/apple-touch-icon.png` in the child theme and theme fallback picks it up. To use another file or size, declare the link in your child's `Magento_Theme/layout/default_head_blocks.xml`, for example `<link src="images/touch-icon.png" rel="apple-touch-icon" sizes="180x180"/>`. Nebula Storefront then leaves its default out, so the page carries one touch icon.

## Set the gallery image sizes

The product gallery announces its slide width to the browser through `sizes`. The stock value matches the 50/50 product page column at the container's maximum width. A theme that changes the media column sets its own value, without overriding the template. The first of these that is set wins:

1. A `sizes` argument on the gallery block, in your child's `Magento_Catalog/layout/catalog_product_view.xml`:

   ```xml
   <referenceBlock name="product.media">
       <arguments>
           <argument name="sizes" xsi:type="string">(min-width: 68rem) min(calc((100vw - 7rem) * 0.6), 700px), calc(100vw - 2rem)</argument>
       </arguments>
   </referenceBlock>
   ```

2. `layout.sizes` in the manifest of the active gallery variant.
3. A `gallery_sizes` var of `Magento_Catalog` in your child's `etc/view.xml`:

   ```xml
   <vars module="Magento_Catalog">
       <var name="gallery_sizes">(min-width: 68rem) min(calc((100vw - 7rem) * 0.6), 700px), calc(100vw - 2rem)</var>
   </vars>
   ```

## Where Tailwind utilities do not work

Do not write Tailwind utility classes in a module template. The theme's Tailwind build scans the theme, not your module, and it runs at build time on a machine with Node, which a production Magento does not have. Utilities written in a module template compile nowhere, and the page renders with all its content and no layout. Ship a [module stylesheet](/storefront/developer/extending/from-a-module/#ship-a-module-stylesheet) instead. The other styling limits are listed on [Bring your own CSS](/storefront/developer/extending/bring-your-own-css/#limits).

## Placing markup

Nebula Storefront strips the legacy frontend layout deliberately, which is what lets the theme compose from nothing rather than fighting Luma's blocks. A layout XML instruction that targets a container the strip removed silently does nothing, and the failure mode is an empty page region with no error anywhere. The supported route is [Placing your own markup](/storefront/developer/extending/from-a-module/#placing-your-own-markup), which also works on stores that do not have the theme installed.
