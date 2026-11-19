<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Bundle\Model\Product\Type as BundleType;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\GroupedProduct\Model\Product\Type\Grouped;

/**
 * The child products a composite product page shows: the variants of a configurable, the items of a
 * grouped or bundle product. Enabled children only, at most MAX_ITEMS.
 *
 * Children come from the product's type instance, which caches them on the product, so the product
 * page's own option rendering and this module load them once. `instanceof` against a type class that is not
 * installed is false, so the module requires none of the three product type modules (composer suggests them).
 */
class ProductRelations
{
    public const MAX_ITEMS = 100;

    /**
     * The variants of a configurable product and the attributes they differ in, or null for any other type.
     *
     * @return array{attributes: list<array{code: string, label: string}>, products: list<Product>}|null
     */
    public function variants(Product $product): ?array
    {
        $type = $product->getTypeInstance();
        if (!$type instanceof Configurable) {
            return null;
        }

        $attributes = [];
        foreach ($type->getConfigurableAttributes($product) as $configurable) {
            $attribute = $configurable->getProductAttribute();
            if ($attribute === null) {
                continue;
            }
            $attributes[] = [
                'code' => (string) $attribute->getAttributeCode(),
                'label' => (string) ($configurable->getLabel() ?: $attribute->getStoreLabel()),
            ];
        }

        return ['attributes' => $attributes, 'products' => $this->enabled($type->getUsedProducts($product))];
    }

    /**
     * The items of a grouped product, or the selections of a bundle product (each product once).
     * Empty for any other type.
     *
     * @return list<Product>
     */
    public function items(Product $product): array
    {
        $type = $product->getTypeInstance();
        if ($type instanceof Grouped) {
            return $this->enabled($type->getAssociatedProducts($product));
        }
        if ($type instanceof BundleType) {
            $selections = $type->getSelectionsCollection($type->getOptionsIds($product), $product);

            return $this->enabled($selections);
        }

        return [];
    }

    /**
     * @param iterable<mixed> $products
     * @return list<Product>
     */
    private function enabled(iterable $products): array
    {
        $enabled = [];
        foreach ($products as $child) {
            if (!$child instanceof Product || !$child->getId() || isset($enabled[(int) $child->getId()])) {
                continue;
            }
            if ((int) $child->getStatus() !== Status::STATUS_ENABLED) {
                continue;
            }
            $enabled[(int) $child->getId()] = $child;
            if (count($enabled) >= self::MAX_ITEMS) {
                break;
            }
        }

        return array_values($enabled);
    }
}
