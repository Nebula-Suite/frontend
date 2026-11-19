<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Model\Product;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\LinkedProducts;

/**
 * The Product's `isRelatedTo` and `isAccessoryOrSparePartFor` lists, from the related, up-sell and
 * cross-sell links mapped in the settings.
 *
 * Each linked product is a reference: `@type`, `@id` (its own page's Product `@id`), `name` and
 * `url`, never a full node. Two link types mapped to the same property share one list without
 * duplicates. `isAccessoryOrSparePartFor` says "this product is an accessory for the linked
 * products", so map the link type the shop fills that way (for example the related links on spare
 * parts that point at the machine).
 *
 * merge() adds the references to a node that may already hold the property (a grouped or bundle
 * product's own items in `isRelatedTo`): those stay first, and a link to a product already listed
 * there by url is not added again.
 */
class ProductLinks
{
    /** Linked products per property, to keep the snippet small. */
    public const MAX_PER_PROPERTY = 10;

    public function __construct(
        private readonly Config $config,
        private readonly LinkedProducts $linkedProducts
    ) {
    }

    /**
     * The properties to merge into the Product node; empty when nothing is mapped or linked.
     *
     * @return array<string, list<array<string, string>>>
     */
    public function build(Product $product): array
    {
        $node = [];
        foreach (LinkedProducts::TYPES as $type) {
            $property = $this->config->getRelationProperty($type);
            if ($property === null) {
                continue;
            }
            foreach ($this->linkedProducts->get($product, $type, self::MAX_PER_PROPERTY) as $linked) {
                $name = trim($linked['name']);
                $url = $linked['url'];
                $id = $url . '#product';
                if ($name === '' || $url === '' || isset($node[$property][$id])) {
                    continue;
                }
                if (count($node[$property] ?? []) >= self::MAX_PER_PROPERTY) {
                    break;
                }
                $node[$property][$id] = ['@type' => 'Product', '@id' => $id, 'name' => $name, 'url' => $url];
            }
        }

        return array_map('array_values', $node);
    }

    /**
     * The node with the link references added after any entries it already has under that property.
     *
     * @param array<string, mixed> $node
     * @return array<string, mixed>
     */
    public function merge(array $node, Product $product): array
    {
        foreach ($this->build($product) as $property => $references) {
            $existing = is_array($node[$property] ?? null) ? $node[$property] : [];
            $urls = array_column($existing, 'url');
            foreach ($references as $reference) {
                if (!in_array($reference['url'], $urls, true)) {
                    $existing[] = $reference;
                }
            }
            $node[$property] = $existing;
        }

        return $node;
    }
}
