# nebula/module-product-label-storefront
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45)

> Read-only mirror of [nebula-admin/code/Nebula/ProductLabelStorefront](https://github.com/Nebula-Suite/nebula-admin/tree/main/code/Nebula/ProductLabelStorefront). Open issues and pull requests there.

Nebula_ProductLabelStorefront draws the labels of [nebula/module-product-label](../ProductLabel/README.md) on the product card of the NFT storefront.

```sh
composer require nebula/module-product-label-storefront:^1.0
php bin/magento setup:upgrade
```

It needs `nebula/magento2-storefront-core`. Without it, leave this module out: the label module on its own renders on the product page only through NFT's gallery container, and has no class that names nft-core.

The licence is not decided yet (see [LICENSE.md](LICENSE.md)). Original author and third-party notices are retained.
