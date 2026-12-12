# Nebula Checkout ⇢ StoreInfo bridge
![Nebula Theme](https://img.shields.io/badge/Nebula-Theme-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

Renders the Siteation **StoreInfo** content into the [Siteation
checkout](https://github.com/Nebula-Suite/magento2-checkout)'s marketing zones, with **no
Hyvä dependency**:

- **Payment / trust badges** above the pay button (`checkout.trust` zone): a
  secure-checkout seal + the store's accepted payment marks, from
  `siteation/magento2-storeinfo-payments` (the store's active gateways) rendered via the
  framework-agnostic `siteation/magento2-icons-payment`.
- **USP / value strip** in the checkout footer (`checkout.footer` zone): the merchant's
  `siteation/magento2-storeinfo-usps` rows (icon + text), configured once for the whole
  store.

This is an **optional** bridge: the core checkout stays self-contained; install this only
if you want StoreInfo content in the checkout. Everything renders in the checkout's own
semantic `.c-*` classes + `--checkout-*` tokens, so it tracks the active checkout skin and
needs no template override.

## Installation

```bash
composer require nebula/magento2-checkout-storeinfo
bin/magento setup:upgrade
```

Pulls in `magento2-checkout`, `magento2-storeinfo-usps`, `magento2-storeinfo-payments`
and `magento2-icons-payment`.

## Configuration

Stores → Configuration → **Siteation → Checkout (Native) → Marketing**:

- **Show Payment / Trust Badges** (default: yes) + **Payment Badge Style** (default / flat
  / mono). Which marks appear is driven by *Siteation → Payment Methods* (active gateways).
- **Show USP / Value Strip** (default: yes) + **USP Location** (which StoreInfo USPs
  location to show; default `footer`). USP rows come from *Siteation → USPs*.

## Notes

- **Framework-agnostic**: works on Luma, Hyvä, Nebula or any theme (no Hyvä runtime).
- On a `Nebula_LayoutStrip` theme (e.g. Nebula Storefront), this module's checkout layout is
  excluded from the strip via `etc/di.xml` so its blocks survive (inert on other themes).

## License

Free and open source under the dual [OSL 3.0](https://opensource.org/license/osl-3-0) and [AFL 3.0](https://opensource.org/license/afl-3-0) licenses. Copyright (c) 2026 Siteation. See [LICENSE](LICENSE).

## Source

This repository is a read only mirror, generated from [`packages/magento2-checkout-storeinfo`](https://github.com/Nebula-Suite/nebula-storefront/tree/main/packages/magento2-checkout-storeinfo). Open changes and issues there.
