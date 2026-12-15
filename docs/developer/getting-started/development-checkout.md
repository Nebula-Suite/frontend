---
title: Development checkout
description: "Wire the Nebula Storefront monorepo into a Magento install as a development checkout, for changing the stack rather than consuming a release."
template: task
edition: free
related:
  - /storefront/developer/getting-started/installation/
  - /storefront/developer/getting-started/workflow/
  - /storefront/developer/operations/testing-ci/
---

Use this page when you want to change the stack: edit a package, rebuild the theme, run the tests against a
real store. If you only want to use the stack, follow [Installation](/storefront/developer/getting-started/installation/) instead.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#before-you-start">Before you start</a></h3>
<p class="card-body">Magento, PHP and Node versions.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#1-clone-the-monorepo">1. Clone the monorepo</a></h3>
<p class="card-body">One clone holds every package.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#2-add-the-path-repository">2. Add the path repository</a></h3>
<p class="card-body">Composer links the packages by symlink.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#3-install-what-you-need">3. Install what you need</a></h3>
<p class="card-body">Pick the packages for your store.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#4-build-the-theme-assets">4. Build the theme assets</a></h3>
<p class="card-body">Vite builds per package.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#5-activate-the-theme">5. Activate the theme</a></h3>
<p class="card-body">Set the theme and flush the cache.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#guardrails">Guardrails</a></h3>
<p class="card-body">Commands that break a development checkout.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## Before you start

| | |
|---|---|
| Magento | 2.4.9, the only version the stack is verified against (`magento/framework: ~103.0.9`) |
| PHP | 8.3 or 8.4 tested; every package declares `~8.3.0 || ~8.4.0 || ~8.5.0`, Magento 2.4.9's own range |
| Node | 22+. Install the theme's Vite build per package, see [step 4](#4-build-the-theme-assets) |

</section>

<section class="panel">

## 1. Clone the monorepo

Clone it into the target environment, as its own checkout:

```bash
cd <magento-root>
mkdir -p package-source
git clone git@github.com:Nebula-Suite/frontend.git package-source/frontend
```

:::caution[One clone per install]
Do not point a second Magento install at an existing checkout. Two installs sharing one working tree share
the Vite `dist/` and the checked out branch, so a rebuild or a branch switch on one side silently changes
what the other serves. Each install's `pub/static` symlinks also resolve into the same source. Give every
environment its own clone.
:::

</section>

<section class="panel">

## 2. Add the path repository

In the Magento root `composer.json`, the `url` must reach `src/*` inside the clone. A generic path
repository such as `package-source/*` matches the monorepo root package (`nebula/frontend`, type `project`)
and never reaches the packages. The install appears to succeed while `module:status` lists no `Nebula_Storefront*`
module at all.

```bash
composer config repositories.nebula-frontend path 'package-source/*/src/*'
```

This writes:

```json
{
  "name": "nebula-frontend",
  "type": "path",
  "url": "package-source/*/src/*",
  "options": { "symlink": true }
}
```

Path packages take their version from git, so the `^1.0` constraints resolve from `main` without a `version` field.

<p><button type="button" class="btn" commandfor="co-versions" command="show-modal" aria-haspopup="dialog">Show how versions resolve</button></p>

<dialog id="co-versions" class="doc-dialog" aria-labelledby="co-versions-title" closedby="any">
<div class="doc-dialog-head">
<h2 id="co-versions-title">Package versions</h2>
<button type="button" class="btn" commandfor="co-versions" command="close">Close</button>
</div>
<div class="doc-dialog-body">

No package declares a `version` field, so a path package takes its version from git. Composer aliases
`dev-main` to `1.3.x-dev` through `extra.branch-alias`, and its feature branch guesser resolves a branch that
descends from `main` to `dev-main` too. The intra-stack `^1.0` constraints are therefore satisfied from `main`
and from any ordinary working branch, and `options.versions` is not needed.

Add it only when the guesser has nothing to find: an orphan branch, a shallow clone with no `main`, or a
detached HEAD.

```json
"options": {
  "symlink": true,
  "versions": {
    "nebula/magento2-checkout": "1.3.x-dev",
    "nebula/magento2-checkout-storeinfo": "1.3.x-dev",
    "nebula/magento2-csp-utilities": "1.3.x-dev",
    "nebula/magento2-layout-strip": "1.3.x-dev",
    "nebula/magento2-storefront-core": "1.3.x-dev",
    "nebula/magento2-storefront-stack": "1.3.x-dev",
    "nebula/magento2-theme-storefront": "1.3.x-dev"
  }
}
```

Path repositories ignore tags, which is why the version comes from the branch. Bump these to `1.4.x-dev` when
`main` opens for 1.4.

</div>
</dialog>

</section>

<section class="panel">

## 3. Install what you need

For admin side work only (config screens, the variant picker, styling Nebula Storefront's admin surface):

```bash
composer require nebula/magento2-storefront-core:^1.0
```

Three packages land, because `nft-core` pulls `layout-strip` and `csp-utilities`. `layout-strip` is frontend
only and opt in per theme. It acts only on a frontend theme listed (or descending from one listed) in the
`themeCodes` argument of `StorefrontThemeMatcher`, default `Nebula/Storefront`. It does not touch your admin theme
and does not strip your storefront unless you activate a Nebula Storefront theme. Verify with
`bin/magento nebula:layout-strip:status`, which prints every frontend theme and whether it qualifies.

For the full storefront:

```bash
composer require nebula/magento2-storefront-stack:^1.0
bin/magento module:enable Nebula_LayoutStrip Nebula_Checkout Nebula_CspUtilities Nebula_StorefrontCore
bin/magento setup:upgrade
```

Name the modules rather than using `--all`. On an environment where anything is deliberately disabled
(two factor authentication, for instance), `--all` silently switches it back on.

If `module:enable` reports that `generated/code` cannot be deleted, it aborts before writing `config.php`
and the modules stay unregistered, even though the command looks like it half succeeded. Rename the
directory and recreate it, then run the command again:

```bash
mv generated/code generated/code.old && mkdir generated/code
```

</section>

<section class="panel">

## 4. Build the theme assets

The root `package.json` is a dependency free task runner. Npm workspaces are not used, because hoisting
builds the theme against another package's Vite instead of its own locked version and silently changes the
bundle. Install per package:

```bash
cd src/magento2-theme-storefront/web && npm ci && npm run build
```

</section>

<section class="panel">

## 5. Activate the theme

Storefront work only. `nft-core` ships a `Setup/RecurringData` script, so `setup:upgrade` already points the
default scope at Nebula Storefront. It claims the storefront once per install and records that it did. Set the theme
manually under Content > Design > Configuration if you need a different scope, or if the install has already
been claimed. Then flush the cache:

```bash
bin/magento cache:flush
```

### Unable to find a physical ancestor for a theme

If every storefront page returns a 500 with "Unable to find a physical ancestor for a theme 'Nebula Storefront'",
the database carries a stale theme row: a physical theme that Magento relabelled as virtual (`type = 1`)
while its files were missing. The theme registration guard in `nft-core` prevents this for `Nebula/*` themes,
and promotes such a row back to physical on the next `setup:upgrade` once its files are present, so run
`bin/magento setup:upgrade` first. Theme rows are cached without a cache tag, so the error can appear long
after the cause, on the first `cache:flush`. If the guard is not installed yet, check and repair by hand:

```sql
SELECT theme_id, theme_path, type FROM theme WHERE theme_path = 'Nebula/Storefront';
UPDATE theme SET type = 0 WHERE theme_path = 'Nebula/Storefront' AND area = 'frontend';
```

A physical theme is `type = 0`. Flush the cache afterwards.

</section>

<section class="panel">

## Guardrails

**Never run `setup:static-content:deploy -f`.** Use `cache:flush`, or rebuild the theme assets.

**After moving or re-pointing any package's source path, clear `pub/static`:**

```bash
rm -rf pub/static/frontend pub/static/adminhtml
bin/magento cache:flush
```

In developer mode the static files are symlinks into the package. When they go stale they break silently:
pages keep returning 200 while assets 404, so only a browser check catches it.

**A package pinned to `^1.0` is not touched by `composer update "nebula/*"`.** After any path move, check
every symlink in `vendor/nebula/` rather than trusting the lock diff.

**After changing any Composer constraint, remove `vendor` and `composer.lock` and resolve from scratch.**
`composer analyse` does not re-resolve, so an already installed `vendor/` hides breakage entirely, while a CI
run of `composer update` does not.

</section>
