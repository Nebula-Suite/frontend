---
title: PHPStan static analysis
description: "How PHPStan runs at level 6 across the Nebula Storefront packages, and how to read an always false verdict on a framework return value."
template: concept
edition: free
related:
  - /storefront/developer/operations/testing-ci/
  - /storefront/developer/operations/test-pitfalls/
---

Nebula Storefront runs PHPStan across every PHP package from the monorepo root, with no baseline.

- PHPStan at **level 6**, made Magento-aware by the `bitexpert/phpstan-magento` extension (DataObject magic-getter reflection, ObjectManager return types, collection/service-contract rules), run across the packages from the monorepo's root Composer harness.
- **Zero baseline, every package.** All five analysed PHP packages, `magento2-storefront-core`, `magento2-csp-utilities`, `magento2-layout-strip`, `magento2-checkout` and `magento2-checkout-storeinfo`, are green at level 6 with no `phpstan-baseline.neon` anywhere. The initial 39-entry baseline on nft-core was burned down by typing the code (docblocks only, no runtime change), so any new untyped code fails immediately.
- The only suppressions are small, documented `ignoreErrors` blocks for Magento-symbol gaps the extension can't resolve and deliberate runtime guards that must not be "fixed", none are Nebula Storefront bugs. `magento2-checkout-storeinfo` carries one further block: it hard-requires three Siteation packages that are **not** members of this monorepo and are not on Packagist, so neither the dev harness nor CI can resolve them and the analyser cannot see those classes. Those ignores describe the analysis environment, not the code.
- Level 6 is the highest level that stays reasonable on Magento code while enforcing value types on iterables and param/return types. Pushing past it is a possible later hardening step.
- Run locally with `composer analyse` from the repository root. A portable bootstrap resolves all three layouts, a standalone package checkout, the monorepo root, and a host Magento install, so one `phpstan.neon` works everywhere.

## "Always false" against a framework return value is a prompt to go read, not a licence to delete

The analyser reads a **declared** type and tells you what follows from it. It cannot see whether the
implementation honours that declaration. So a verdict of *"negated boolean expression is always false"* on a
guard is a **hypothesis about the implementation**, not a fact about it, and removing a runtime check on the
strength of it is only safe once the two have been confirmed to agree.

Where the check is against **your own code**, the declaration and the implementation are the same artefact and
the verdict is usually just right. Where it is against a **framework or third-party return value**, they are
two artefacts and can disagree.

Both halves happened on 2026-08-13, in this codebase and next door:

* **Confirmed, so the deletion was safe.** PHPStan called `!$currentTheme` always-false in
  the storefront claim's `storefrontIsUnclaimed()` (then `SetDefaultTheme`, now `Setup/RecurringData`). `ThemeProvider::getThemeById()` was read first: every path
  returns a theme object, an *unloaded* one when the id does not exist, so `getId()`, not null, is the
  correct emptiness signal. `ThemeProviderInterface` is bound in exactly one place. The check went, and the
  reasoning stayed in a comment at the call site so nobody re-derives it.
* **Not confirmed, and the deletion was a bug.** A neighbouring package deleted a `=== false` branch because
  the analyser called it dead. `fetchOne()` is declared as returning `string` and returns `false` when there
  is no row, so the declared type was simply untrue. Harmless in one call site by luck; not harmless in
  another. Casting before comparing survives both spellings and needs no argument about which is true.

The rule is not "distrust the analyser", that costs more than it saves. It is: **when the verdict concerns a
value you did not write, go and read the function.**

Back to [Testing & CI](/storefront/developer/operations/testing-ci/).
