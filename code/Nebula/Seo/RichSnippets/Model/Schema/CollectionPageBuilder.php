<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\Product;
use Magento\Framework\Data\Collection;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * CollectionPage with an ItemList of the products the category page lists.
 *
 * The source is the layout's `category.products.list` block (Magento\Catalog\Block\Product\ListProduct,
 * which NFT renders in the content). The JSON-LD block sits in before.body.end, so the list has already
 * rendered and its collection carries the toolbar's page, page size and sort order: the ItemList holds
 * the same products in the same order as the grid. A collection that is not loaded yet (the list block
 * did not render, or rendered elsewhere) prints nothing rather than loading a list the page does not show.
 *
 * Only `url` and `position` per item: no names or prices, so nothing depends on the visitor (B2B prices
 * are per customer and the page is in the full page cache).
 */
class CollectionPageBuilder implements SchemaBuilderInterface
{
    public const LIST_BLOCK = 'category.products.list';

    public function __construct(
        private readonly Config $config,
        private readonly LayoutInterface $layout,
        private readonly LayerResolver $layerResolver,
        private readonly UrlInterface $url
    ) {
    }

    public function build(): ?array
    {
        if (!$this->config->isCategoryEnabled()) {
            return null;
        }

        $block = $this->layout->getBlock(self::LIST_BLOCK);
        if (!$block instanceof ListProduct) {
            return null;
        }
        $collection = $block->getLoadedProductCollection();
        if (!$collection instanceof Collection || !$collection->isLoaded()) {
            return null;
        }

        $offset = max(0, ((int) $collection->getCurPage() - 1) * (int) $collection->getPageSize());
        $urls = [];
        foreach ($collection as $product) {
            if ($product instanceof Product) {
                $urls[] = (string) $product->getProductUrl();
            }
        }

        $category = $this->layerResolver->get()->getCurrentCategory();

        return self::fromUrls(
            $urls,
            $offset,
            (string) $category?->getName(),
            strtok($this->url->getCurrentUrl(), '?#') ?: ''
        );
    }

    /**
     * Turns product URLs into a CollectionPage whose mainEntity is an ItemList. Positions count on from
     * `$offset` (the items on earlier pages), so page 2 of 24 per page starts at 25. Empty URLs are
     * skipped; no URLs at all is no list.
     *
     * @param list<string> $urls
     * @return array<string, mixed>|null
     */
    public static function fromUrls(array $urls, int $offset, string $name, string $pageUrl): ?array
    {
        $items = [];
        foreach ($urls as $url) {
            $url = trim($url);
            if ($url === '') {
                continue;
            }
            $items[] = [
                '@type' => 'ListItem',
                'position' => $offset + count($items) + 1,
                'url' => $url,
            ];
        }

        if ($items === []) {
            return null;
        }

        $node = ['@type' => 'CollectionPage'];
        $name = trim(html_entity_decode(strip_tags($name), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($name !== '') {
            $node['name'] = $name;
        }
        if ($pageUrl !== '') {
            $node['url'] = $pageUrl;
        }
        $node['mainEntity'] = [
            '@type' => 'ItemList',
            'numberOfItems' => count($items),
            'itemListElement' => $items,
        ];

        return $node;
    }
}
