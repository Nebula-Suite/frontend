# Changelog

## [Unreleased]

- Renamed from `nebula/module-product-label-nft` (`Nebula_ProductLabelNft`) to `nebula/module-product-label-storefront` (`Nebula_ProductLabelStorefront`). The package replaces the old name. A data patch removes the stale `setup_module` row of the old module.

## [1.2.0] - 2026-10-13

- Initial release of `nebula/module-product-label-nft`: draws product labels on the NFT product card through nft-core's card label provider pool. Split from `nebula/module-product-label` so a store without nft-core compiles.
