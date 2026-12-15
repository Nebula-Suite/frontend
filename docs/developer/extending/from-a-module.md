---
title: Extending the theme from a module
description: "How a third-party module styles its own templates on this theme, one plain stylesheet, collected and linked at runtime, with no theme edit and no Node."
template: concept
edition: free
related:
  - /storefront/developer/extending/child-theme/
  - /storefront/developer/architecture/overview/
  - /storefront/developer/operations/security-csp/
---

A module should be able to ship its own look without editing the theme, without a build step, and
without knowing anything about the theme's internals. On this theme that is one file.

## At a glance

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#ship-a-module-stylesheet">Ship a module stylesheet</a></h3>
<p class="card-body">One plain CSS file, collected at runtime.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#why-not-layout-xml">Why not layout XML</a></h3>
<p class="card-body">Why the module file replaces layout XML edits.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#registering-behaviour">Registering behaviour</a></h3>
<p class="card-body">One script file, with the hazards that bite first.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#placing-your-own-markup">Placing your own markup</a></h3>
<p class="card-body">Strip rules, stores without the theme, limits.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#changing-the-create-account-link">Changing the create account link</a></h3>
<p class="card-body">A worked example on the header block.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Ship a module stylesheet

```
<your module>/view/frontend/web/css/module.css
```

That is the whole contract. Every enabled module that ships that file gets a `<link>` in the
storefront `<head>`, on every skin, from `bin/magento setup:upgrade` alone.

Write plain CSS that consumes the theme's design tokens with literal fallbacks:

```css
.acme-widget {
    color: var(--color-primary, #2563eb);
    padding: var(--spacing, 0.25rem);
    border-radius: var(--radius-control, 0.25rem);
}
```

The tokens are what make one file enough. They are redefined by the active skin and by dark mode, so
a rule written once follows both. The fallbacks are what make the same file survive on a theme that
defines no tokens at all.

### What you get

- **Every skin, one file.** The link is emitted whichever skin is active. A skin changes token
  values, never the stylesheet.
- **No rebuild.** The file is a normal `web/` asset, deployed by Magento's static pipeline. Nothing
  in this path involves Node.
- **A theme can still override you.** The stylesheet is linked by asset id, so a theme that ships
  `<theme>/Vendor_Module/web/css/module.css` replaces yours through the normal view-file fallback.
- **A predictable cascade.** Module stylesheets load in module-name order, before the theme bundle.

### Two rules worth keeping

- **Scope your selectors to your own markup.** A module stylesheet loads outside the skin's cascade
  layers, so an unlayered rule of yours beats a layered rule of the theme's whatever the order. A
  rule named after a utility (`.gap-4`) will fight the skin that defines it; a rule under your own
  wrapper will not.
- **Do not write Tailwind utility classes in your templates.** The theme's Tailwind build scans the
  theme, not you, and it runs at build time on a machine with Node, which a production Magento does
  not have. Utilities written in a module template compile nowhere and the page renders with all its
  content and no layout. This is a limitation of the scan, not of your module: the stylesheet above
  is the supported route, and it has no such gap.

</section>

<section class="panel">

## Why not layout XML

`<head><css src="Vendor_Module::css/module.css"/>` in your own `default.xml` will not work here, and
it fails silently. The theme strips module frontend layout XML by design, `<css>` included, so
nothing errors, nothing logs, and your stylesheet simply never loads. The module stylesheet above
exists precisely so you do not need that file.

The same stripping applies to blocks and containers your module declares in layout. If your module
adds storefront markup through layout XML, that part still needs a theme-level opt-out today; the
stylesheet no longer does.

</section>

<section class="panel">

## Registering behaviour

Ship a prebuilt bundle at:

```
<your module>/view/frontend/web/js/module.js
```

An ES module, built by you or hand-written. Every enabled module that ships one gets a
`<script type="module">` after the theme's own bundle, on every page. Build it however you like:
the store never builds it, so your toolchain is your business.

```js
if (!window.__acmeWidgetReady) {
    window.__acmeWidgetReady = true;

    document.addEventListener('alpine:init', () => {
        const { Alpine } = window;

        Alpine.data('acmeWidget', () => ({
            open: false,
            toggle() {
                this.open = !this.open;
            },
        }));
    });
}
```

Three mistakes break a module bundle quietly: an unguarded registration, a top level `window.Alpine` read and an expression with two statements.

<p><button type="button" class="btn" commandfor="mod-hazards" command="show-modal" aria-haspopup="dialog">Show the three hazards</button></p>

<dialog id="mod-hazards" class="doc-dialog" aria-labelledby="mod-hazards-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="mod-hazards-title">Three hazards and why timing works</h2>
<button type="button" class="btn" commandfor="mod-hazards" command="close">Close</button>
</div>
<div class="doc-dialog-body">

**1. Guard the registration.** One bundle can be emitted by more than one tag on a page. The browser
downloads it once and runs the body per tag, and registering the same component twice throws. The
theme's own feature bundles carry the same guard.

**2. Read `window.Alpine` inside the callback, never at the top level.** Your bundle and the theme's
are all deferred ES modules, so they run in document order, and which side of the theme's bundle you
land on is not yours to decide. Inside the `alpine:init` listener it is always there, because that
event is what `Alpine.start()` dispatches.

**3. One statement per template expression.** The theme runs Alpine's CSP build, which *parses*
expressions rather than evaluating them. `x-on:click="count++; save()"` is unparseable: it fails on
the click, silently, with nothing at build time to warn you. Name a method instead and put the logic
in the component. Check your own templates with the theme's linter, which takes a directory:

```bash
node <theme>/tools/lint-alpine-expressions.mjs /path/to/your/module
```

<h3>Why this works without you doing anything about timing</h3>

`Alpine.start()` is deferred to `DOMContentLoaded`, and deferred module scripts all run before that.
So your listener is attached in time on every page, every time, without your module knowing the
theme's bundle exists or caring where it sits in the document.

</div>
</dialog>

The theme publishes one type file with no imports, and a complete example module proves the route on every verification run.

<p><button type="button" class="btn" commandfor="mod-types" command="show-modal" aria-haspopup="dialog">Show types and the worked example</button></p>

<dialog id="mod-types" class="doc-dialog" aria-labelledby="mod-types-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="mod-types-title">Types and a worked example</h2>
<button type="button" class="btn" commandfor="mod-types" command="close">Close</button>
</div>
<div class="doc-dialog-body">

`<theme>/web/types/storefront.d.ts` is the published surface: `AlpineComponent<T>`, the magics, the store,
and `window.Alpine`. **Copy it, or reference it from your `tsconfig.json`.** It has no imports at
all, not even `alpinejs`, precisely so it survives being copied into a toolchain that has never
heard of this theme.

```ts
const acmeWidget = (): AlpineComponent<{ open: boolean; toggle(): void }> => ({
    open: false,
    toggle() {
        this.open = !this.open;
    },
});
```

<h3>A worked example</h3>

`dev/fixtures/Acme_AlpineProbe` in the theme repository is a complete module that does exactly this
and nothing else: a stylesheet, a bundle, a `registration.php`, and no PHP beyond it. It is exercised
by a browser test on every verification run, on a real Composer install with no Node present.

</div>
</dialog>

A configurable product dispatches `nft-configurable-selection-changed` on every change of choice. Listen on `window` to hear every product on the page.

<p><button type="button" class="btn" commandfor="mod-event" command="show-modal" aria-haspopup="dialog">Show the event and its fields</button></p>

<dialog id="mod-event" class="doc-dialog" aria-labelledby="mod-event-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="mod-event-title">Following a configurable product's options</h2>
<button type="button" class="btn" commandfor="mod-event" command="close">Close</button>
</div>
<div class="doc-dialog-body">

A configurable product's options dispatch `nft-configurable-selection-changed` whenever what the
shopper has chosen changes. That covers a swatch or dropdown choice, a dropdown set back to its
empty `Choose ...` entry, an option cleared because another choice ruled it out, and a selection
read from the URL. Picking the same swatch again changes nothing and dispatches nothing, and neither does a cart
line opened for editing. The event bubbles, so a listener on `window` hears every product on the
page, the product page and every listing tile alike.

```ts
window.addEventListener('nft-configurable-selection-changed', (event) => {
    const { productId, attributeId, selected, childProductId } = event.detail;
});
```

| Field | Value |
| --- | --- |
| `productId` | The configurable product, as a string |
| `attributeId` | The attribute the shopper changed, or `null` for a selection taken from the URL |
| `selected` | Attribute id to option id for every attribute, with `''` for one not chosen yet |
| `childProductId` | The child product the choice resolves to, or `null` until every attribute is chosen |

`StorefrontConfigurableSelectionChangedDetail` in `storefront.d.ts` types the detail, and `window.addEventListener`
picks it up by the event name.

</div>
</dialog>

</section>

<section class="panel">

## Placing your own markup

Ship layout XML as you normally would, and **declare the blocks you need kept**:

```xml
<!-- your module's etc/di.xml -->
<type name="Nebula\LayoutStrip\Model\StripRules">
    <arguments>
        <argument name="keptBlocks" xsi:type="array">
            <item name="Acme_Widget" xsi:type="array">
                <item name="catalog_product_view.xml" xsi:type="array">
                    <item name="acme.widget.badge" xsi:type="boolean">true</item>
                </item>
            </item>
        </argument>
    </arguments>
</type>
```

Without that, the theme strips your blocks. It strips module layout XML by design, and it does so
silently: the file parses, nothing errors, and your block is not on the page.

The `keptBlocks` declaration is inert on a stock Magento store, and one command shows whether your block survived the strip.

<p><button type="button" class="btn" commandfor="mod-check" command="show-modal" aria-haspopup="dialog">Show the check steps</button></p>

<dialog id="mod-check" class="doc-dialog" aria-labelledby="mod-check-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="mod-check-title">Stores without the theme, and checking the result</h2>
<button type="button" class="btn" commandfor="mod-check" command="close">Close</button>
</div>
<div class="doc-dialog-body">

That declaration is **inert where the strip package is absent**. `setup:di:compile` passes and
nothing warns, because a class named only as the *subject* of DI configuration is never resolved if
nothing instantiates it, and everything inside it is strings and booleans. So one `di.xml` works on a
Nebula storefront and on a stock one, and you do not need a compatibility module or a conditional
dependency.

*The reverse is not true and is worth knowing: a class of yours in the **object** position (a
constructor argument, or a `<plugin type>` on a class that does exist) is reflected on, and a
missing one breaks `setup:di:compile` outright.*

<h3>Did it work?</h3>

```bash
bin/magento nebula:layout-strip:build Nebula/Storefront
```

This generates the stripped copy of every module layout file under `var/nebula/layout-strip`, at
`Nebula_Storefront/<Module_Name>/<hash>/<file.xml>`. Your block should be in your file's copy. If it is not,
the name in `keptBlocks` does not match the block name in your layout file; nothing reports that
mismatch for you, so compare the two.

</div>
</dialog>

### Limits worth knowing

* **Blocks only.** `<css>`, `<script>`, `<link>` and other head assets are not keepable this way.
  Your stylesheet and bundle already have a route that needs no layout XML at all.
* **A wrong declaration costs you your block and nothing else.** It cannot take a storefront down:
  a name that matches nothing is simply not kept.
* **Your markup can still be removed by somebody else** after it survives, with a `remove` in their
  own layout.

</section>

<section class="panel">

## Changing the create account link

The sign in page, the header account menu and the home promo panel render their "Create an account"
link through one view model, `Nebula\StorefrontCore\ViewModel\CreateAccountLink`. With no configuration it
follows Magento: `Magento\Customer\Model\Registration::isAllowed()` decides whether the link shows
(a plugin that closes registration hides it everywhere) and `Magento\Customer\Model\Url::getRegisterUrl()`
is the target.

To override either one, set data keys on the block that renders the link:

| Block | Layout file | Keys |
| --- | --- | --- |
| `customer_form_login` | `customer_account_login.xml` | `create_account_visible`, `create_account_route` |
| `nft.header` | `default.xml` | `create_account_visible`, `create_account_route` |
| `nft.home.promo` | `cms_index_index.xml` | `create_account_visible`, `create_account_route` |

`create_account_visible` is a boolean and `create_account_route` a route path such as
`account-request/index/index`. Hiding the home promo hides its built-in panel; an active
`nft_home_promo` CMS block still renders.

```xml
<referenceBlock name="nft.header">
    <arguments>
        <argument name="create_account_route" xsi:type="string">account-request/index/index</argument>
    </arguments>
</referenceBlock>
```

The theme strips module layout, so the block must be kept, as in
[Placing your own markup](#placing-your-own-markup): add `nft.header` under your `default.xml` in
`keptBlocks`. Without it the argument is dropped without any error and the default link renders.

</section>
