# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and
this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Versions move in **lockstep** across every package in the NFT stack.

## [Unreleased]

## [1.3.0] - 2026-12-13

### Changed

- Version moves with the rest of the storefront stack. No code change.

## [1.2.0]

No changes in this package. The version moves in lockstep with the stack.

## [1.0.0]

First release. Bridges the Siteation StoreInfo modules into the Siteation checkout's marketing zones.

It is **framework-agnostic**, no Hyvä runtime, no theme dependency. It renders in the checkout's own `.c-*`
classes and `--checkout-*` tokens, so it follows the active checkout skin with no template override, on
Luma, Hyvä, Nebula or any other theme.

### Added

- `Block\TrustBadges` + `trust-badges.phtml` → the `checkout.trust` zone: a secure-checkout seal and the
  store's accepted payment marks (StoreInfo Payments plus the framework-agnostic
  `siteation/magento2-icons-payment`), in `default`, `flat` or `mono` styling.
- `Block\Usps` + `footer-usps.phtml` → the `checkout.footer` zone: the merchant's StoreInfo USP rows, at a
  configurable location.
- Configuration under `nebula_checkout/marketing/*`, show toggles, icon style and USP location, with
  `Source\IconStyle` and `Source\UspLocation`.
- `etc/di.xml` excludes the checkout layout from `Nebula_LayoutStrip`, and is inert on themes the strip
  does not apply to.
- Requires `siteation/magento2-storeinfo-payments` at `^2.2`. 2.2.0 is the first release of that
  package without a hard `hyva-themes/magento2-theme-module` requirement, so a caret constraint is
  what keeps the bridge Hyvä-free. An open lower bound would let a resolver select 2.1.0 and pull
  the theme module back in.

### Changed

- **The bridge supersedes the checkout's built-in USP fallback.** When installed it removes
  `Block\Marketing\Usps` from the layout and renders the merchant's StoreInfo USP rows instead, so the two
  never render together. The core's built-in strip exists precisely so that USPs work *without* this bridge.

### Fixed

- **Payment logos in the trust row now carry an accessible name.** Each logo is named with a human-readable
  method label (translatable through the module's `i18n`) instead of being `aria-hidden` with the raw code in a
  `title` tooltip.

### Removed

- The hardcoded `"version": "1.0.0"` in `composer.json`. Under lockstep versioning the git tag is the only
  source of version truth, and a declared version would have pinned this package while its siblings moved.

[Unreleased]: https://github.com/Nebula-Suite/nebula-frontend/commits/main
