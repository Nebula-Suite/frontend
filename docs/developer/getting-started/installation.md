---
title: Installation
description: "Install the Nebula Storefront stack into a Magento 2 project, requirements, the install command, version constraints, and the post-install steps."
template: task
edition: free
related:
  - /storefront/developer/getting-started/stack/
  - /storefront/developer/getting-started/limitations/
  - /storefront/developer/getting-started/troubleshooting/
  - /developer/install/
---

Install the Nebula Storefront stack into a Magento store with one Composer metapackage, then check that the theme qualifies for the layout strip.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#before-you-start">Before you start</a></h3>
<p class="card-body">Magento, PHP and Node versions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#where-the-packages-come-from">Where the packages come from</a></h3>
<p class="card-body">Packagist is not live yet.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#install">Install</a></h3>
<p class="card-body">One metapackage.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#after-install">After install</a></h3>
<p class="card-body">What to run next.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#production-deploys">Production deploys</a></h3>
<p class="card-body">Build the layout strip at deploy time.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#theme-assets">Theme assets</a></h3>
<p class="card-body">Prebuilt, rebuild only after changes.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#verify-the-install">Verify the install</a></h3>
<p class="card-body">Five checks.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#known-limitations">Known limitations</a></h3>
<p class="card-body">Read before going live.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Before you start

| | |
|---|---|
| Magento | 2.4.9, the only version the stack is developed and verified against |
| PHP | 8.3, 8.4 or 8.5. Every package declares `~8.3.0 \|\| ~8.4.0 \|\| ~8.5.0`, Magento 2.4.9's own range |
| Node | 24+, and only if you rebuild theme assets |

The storefront needs no Marketplace credentials of its own. The checkout module has optional integrations
(reCAPTCHA, Mollie) that resolve at runtime and stay dormant when their modules are absent.

</section>

<section class="panel">

## Where the packages come from

:::caution[Packagist is coming]
Free installs will come from Packagist. No `nebula/*` package is published there yet, so `composer require` does not resolve from Packagist today. Until it does, add path repositories over a clone of `Nebula-Suite/frontend`, as on [Development checkout](/storefront/developer/getting-started/development-checkout/). The commands below stay the same once the packages are published.
:::

</section>

<section class="panel">

## Install

```bash
composer require nebula/magento2-storefront-stack
```

The metapackage pulls in the whole storefront: the layout strip, the core module, the theme, and the
checkout. See [The stack](/storefront/developer/getting-started/stack/) for what each package owns.

Composer records a caret constraint such as `^1.0`, which keeps you on the 1.x line.

Every package in the stack carries the **same version**, and their requirements on each other are pinned to
the major. You install one version number, not eight.

### Optional add-ons

Not included in the metapackage, require them only if you want them:

<details>
<summary>Show the add-on commands</summary>

```bash
composer require nebula/magento2-checkout-storeinfo    # StoreInfo USPs + payment marks in checkout
composer require nebula/magento2-checkout-skin-shopify # commercial Shopify-style checkout skin
```

</details>

</section>

<section class="panel">

## After install

```bash
bin/magento setup:upgrade
bin/magento cache:flush
```

`setup:upgrade` sets Nebula Storefront as the default frontend theme automatically, via the
`Nebula\StorefrontCore\Setup\RecurringData` recurring data script. There is no need to enable it in admin
Design Configuration.

The claim is attempted **once per install**, and only on a storefront nobody has chosen: nothing configured,
a dangling theme id, or one of Magento's stock Blank/Luma themes. The attempt is recorded in
`nebula_storefront/setup/default_theme_claimed`, so a theme change made later in the admin is preserved even
though the script itself runs on every `setup:upgrade`. To offer the storefront to Nebula Storefront again, delete that
config row and upgrade.

It is a recurring script rather than a data patch on purpose. Magento registers themes in `Magento_Theme`'s
own recurring script, which runs after every module's data patches, so a patch here cannot see the theme row
on a store that reached this package through `composer require`, and a patch is recorded as applied whether
or not it wrote anything.

</section>

<section class="panel">

## Production deploys

The layout strip writes its stripped layout files on the first request, under `var/nebula/layout-strip`
(or the absolute path set at `nebula/layout_strip/path` in `env.php`). When that directory is read only at
runtime, generate the files during the build instead, after `setup:di:compile`:

<details>
<summary>Show the build command</summary>

```bash
bin/magento nebula:layout-strip:build --prune
```

</details>

`--prune` removes the copies of edited or removed layout files that the build no longer references. A file
that is still missing at runtime is served unstripped, with one critical log entry per file, so the page
keeps rendering with core module markup until the next build.

</section>

<section class="panel">

## Theme assets

The theme ships with its assets **prebuilt**, so a standard install needs no Node toolchain. Rebuild only if
you have changed templates, tokens or theme CSS:

```bash
npm --prefix vendor/nebula/magento2-theme-storefront/web run setup
```

Nothing is wired into Composer's install or update hooks, the build runs only when you invoke it. If it stops because the template class safelist is stale, see [Troubleshooting](/storefront/developer/getting-started/troubleshooting/#the-asset-build-stops-with-the-committed-template-class-safelist-is-stale). See
[Build & assets](/storefront/developer/architecture/build-assets/) for the full pipeline.

:::danger[Never run `setup:static-content:deploy -f`]
In developer mode the theme's static files are symlinks into the package. A forced deploy replaces them with
stale copies, and the failure is silent: pages keep returning 200 while their assets 404. Use
`bin/magento cache:flush` and rebuild the theme assets instead.
:::

</section>

<section class="panel">

## Verify the install

Five checks prove the install: the storefront renders, the console is clean, the theme qualifies, and two audits pass.

<p><button type="button" class="btn" commandfor="inst-verify" command="show-modal" aria-haspopup="dialog">Show the five checks</button></p>

<dialog id="inst-verify" class="doc-dialog" aria-labelledby="inst-verify-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="inst-verify-title">Verify the install: five checks</h2>
<button type="button" class="btn" commandfor="inst-verify" command="close">Close</button>
</div>
<div class="doc-dialog-body">

1. The storefront renders and **Stores > Configuration > Nebula > Nebula Storefront** exists.
2. The browser console is clean. A Content Security Policy violation here means an extension is injecting
   inline JavaScript, see [Security & CSP](/storefront/developer/operations/security-csp/).
3. `bin/magento nebula:layout-strip:status` shows the Nebula Storefront theme as `Qualifies: yes`. A theme that registers but does not
   qualify renders the legacy layout underneath your templates, and the page looks subtly wrong rather than broken.
4. `bin/magento nebula:storefront:csp-audit` reports no errors against your own templates.
5. `bin/magento nebula:storefront:theme-audit` reports no theme row claiming a directory this install does not
   have. **Run this after restoring a database**, which is the way that state arrives: Magento relabels a
   physical theme whose files are gone as "virtual" and keeps its path, and selecting such a theme makes the
   storefront fail with `Required parameter 'theme_dir' was not passed`, which says nothing about missing
   files. The command exits non-zero only when such a row is actually selected somewhere.
   Since nft-core's theme registration guard, `setup:upgrade` promotes such a row back to physical as soon
   as its files are installed, and a `Nebula/*` theme is never relabelled in the first place. See
   [Theme type guard](/storefront/developer/architecture/overview/#theme-type-guard).

</div>
</dialog>

</section>

<section class="panel">

## Known limitations

Read [Known limitations](/storefront/developer/getting-started/limitations/) before going live. It is short, and honest about what this
release does not do.

</section>
