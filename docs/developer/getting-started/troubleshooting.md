---
title: Troubleshooting
description: "Symptoms after installing or upgrading the Nebula Storefront stack, and what causes each one."
template: troubleshooting
edition: free
related:
  - /storefront/developer/getting-started/installation/
  - /storefront/developer/getting-started/limitations/
  - /storefront/developer/operations/bfcache/
---

Each entry below starts from what you see after an install or an upgrade of the Nebula Storefront: an error message quoted as Magento prints it, or a symptom.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#modulestatus-lists-no-nebula_-module">No Nebula modules listed</a></h3>
<p class="card-body">The path glob is wrong.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-storefront-looks-like-luma-underneath">Looks like Luma</a></h3>
<p class="card-body">The layout strip is not applying.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#every-page-returns-500-with-unable-to-find-a-physical-ancestor-for-a-theme">500 on every page</a></h3>
<p class="card-body">A stale theme row.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-storefront-fails-with-required-parameter-theme_dir-was-not-passed">theme_dir not passed</a></h3>
<p class="card-body">A theme row claims a missing directory.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-asset-build-stops-with-the-committed-template-class-safelist-is-stale">Stale safelist</a></h3>
<p class="card-body">The asset build refuses to run.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-skin-or-variant-i-added-does-not-appear-in-the-admin-dropdown">Skin or variant missing</a></h3>
<p class="card-body">Manifests are cached.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#a-skin-switch-does-not-show-on-the-storefront">Skin switch not showing</a></h3>
<p class="card-body">Check the store view scope.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-page-renders-with-all-its-content-and-no-layout">Content without layout</a></h3>
<p class="card-body">Tailwind classes in a module.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#upgrading-across-the-2026-09-21-rename-where-did-my-settings-go">Settings after the rename</a></h3>
<p class="card-body">Config sections moved themselves.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#after-the-rename-the-storefront-points-at-a-theme-that-no-longer-exists">Theme missing after rename</a></h3>
<p class="card-body">A stale theme row remains.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

<section class="panel">

## `module:status` lists no `Nebula_*` module

**Cause:** The path repository glob did not reach inside the clone. It must be `package-source/*/src/*`, not `package-source/*`.

**Fix:** Correct the glob, then run `composer update` rather than `composer install`. Only update mirrors a path package again, and a newly matched one is invisible to install. See [Development checkout](/storefront/developer/getting-started/development-checkout/).

</section>

<section class="panel">

## The storefront looks like Luma underneath

**Cause:** The layout strip is not applying, so the legacy layout is still composing the page. Qualifying is a `di.xml` theme list (`themeCodes` on `StorefrontThemeMatcher`) keyed on the bare theme code, and this is what a mismatch between the registered theme and that list looks like. A theme that registers but does not qualify looks subtly wrong rather than broken, which is why a successful install is not the check.

**Fix:** Run `bin/magento nebula:layout-strip:status`. The Nebula Storefront theme must read `Qualifies: yes`. If it reads `Qualifies: no`, add the bare theme code to that list.

</section>

<section class="panel">

## Every page returns 500 with "Unable to find a physical ancestor for a theme"

**Cause:** A stale theme row.

**Fix:** See [Unable to find a physical ancestor for a theme](/storefront/developer/getting-started/development-checkout/#unable-to-find-a-physical-ancestor-for-a-theme).

</section>

<section class="panel">

## The storefront fails with "Required parameter 'theme_dir' was not passed"

**Cause:** A theme row claims a directory this install does not have. The usual way that state arrives is a restored database: Magento relabels a physical theme whose files are gone as virtual and keeps its path, and selecting such a theme makes the storefront fail with this message, which says nothing about missing files.

**Fix:** Find the row, then install its files or select another theme:

```bash
bin/magento nebula:storefront:theme-audit
```

On a healthy install it prints `Every theme row that claims a directory has one.` It exits non zero only when such a row is actually selected somewhere. Since nft-core's theme registration guard, `setup:upgrade` promotes such a row back to physical as soon as its files are installed. See [Theme type guard](/storefront/developer/architecture/overview/#theme-type-guard).

</section>

<section class="panel">

## The asset build stops with "the committed template-class safelist is stale"

The build prints `generated-sources: the committed template-class safelist is stale.`, followed by the recorded and the actual hash.

**Cause:** A template changed after the safelist of template classes was generated. A class added since then would compile nowhere and its element would render unstyled, so the build refuses to run. On a fresh install this happens when the safelist on `main` has not been generated again since the last template change.

**Fix:** Generate the safelist for this install, then run the build again:

```bash
bin/magento nebula:storefront-tailwind:sources --scanned-only
npm --prefix vendor/nebula/magento2-theme-storefront/web run setup
```

In a clone of the Nebula-Suite/frontend repository, run `php dev/regen-safelist.php` instead, and do not commit the result: `main` generates it again after each merge.

</section>

<section class="panel">

## A skin or variant I added does not appear in the admin dropdown

**Cause:** The registries cache discovered manifests until a cache flush. A manifest whose `key` does not match its filename, or whose JSON does not parse, is skipped rather than reported.

**Fix:** Run `bin/magento cache:flush`. If it still does not appear, check that the `key` matches the filename and that the JSON parses.

</section>

<section class="panel">

## A skin switch does not show on the storefront

**Cause:** This should not happen, because a render affecting configuration change invalidates full page and block cache explicitly. When it does, you are most likely looking at a store view whose scope still holds the old value, because the setting is store scoped.

**Fix:** Check the scope selector in the admin before the cache, and set the skin on the store view you are looking at.

</section>

<section class="panel">

## The page renders with all its content and no layout

**Cause:** Tailwind utility classes were written in a module template. The theme's Tailwind build scans the theme, not your module, so those utilities compiled nowhere.

**Fix:** Move the styling into your module's `view/frontend/web/css/module.css` using tokens. See [Child theme, skins and variants](/storefront/developer/extending/child-theme/).

Never run `setup:static-content:deploy -f` to fix a rendering problem. In developer mode static content is generated on demand, and a forced deploy hides the real cause behind a twenty minute rebuild. Rebuild the theme assets with Vite instead, or flush the cache.

</section>

<section class="panel">

## Upgrading across the 2026-09-21 rename: where did my settings go?

**Cause:** The config sections were renamed from `siteation_nft` and `siteation_checkout` to `nebula_storefront` and `nebula_checkout`. A section rename is invisible to Magento: the admin would render the new section empty while every stored value sat under a path nothing reads.

**Fix:** None needed, they move themselves. Each module ships a data patch that moves its own rows on `setup:upgrade`, preserving scope and scope id. There are two patches rather than one, because `magento2-checkout` installs without any Nebula dependency and a checkout only store would never run a migration that lived in nft-core.

To confirm after upgrading, this should return nothing:

```sql
SELECT path FROM core_config_data WHERE path LIKE 'siteation_%';
```

The Nebula Menu Manager path moved to `nebula_menu/*` in its own repository. A checkout older than the rename carries the `qoliber/`, `Siteation_`, `siteation_nft/` and `siteation:` spellings.

</section>

<section class="panel">

## After the rename the storefront points at a theme that no longer exists

**Cause:** The theme path moved from `frontend/Nebula/Nft` to `frontend/Nebula/Storefront`. (Before that it moved from `frontend/Siteation/Nft`.) Magento registers the new path as a new theme row and leaves the old one behind, so a store configured against the old row keeps pointing at it. `setup:upgrade` moves the selection over (`ThemeCodeRename`, run from the recurring data script, after `Magento_Theme` has registered the new row), so this only shows when that step did not run, for example after a restore of a database taken before the rename without running the upgrade. A child theme of your own must also declare `<parent>Nebula/Storefront</parent>`.

**Fix:** Find the stale rows, then select the theme again once under **Content > Design > Configuration**:

```sh
bin/magento nebula:storefront:theme-audit
```

The command reports theme rows whose files are not installed on this instance, which is exactly what the old row becomes.

</section>
