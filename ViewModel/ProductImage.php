<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote\Item;

/**
 * Resolves a product image URL for a given image role, for the summary line
 * items (which are not product blocks and so lack getImage()). The role
 * (cart_page_product_thumbnail) comes from the theme view.xml.
 */
class ProductImage implements ArgumentInterface
{
    public function __construct(
        private readonly ImageHelper $imageHelper
    ) {
    }

    public function url(ProductInterface $product, string $imageId): string
    {
        return $this->imageHelper->init($product, $imageId)->getUrl();
    }

    /**
     * Resolve the image URL for a summary line item, preferring a configurable
     * item's chosen variant image (its simple_product option) over the parent's
     * base image, so the summary shows the colour/size the customer selected.
     * Mirrors the cart page's resolution and keeps this module self-contained
     * (no dependency on Magento's ItemResolver / configurable_product_image config).
     */
    public function itemUrl(Item $item, string $imageId): string
    {
        $product = $item->getProduct();
        $simpleOption = $item->getOptionByCode('simple_product');
        if ($simpleOption && $simpleOption->getProduct() && $simpleOption->getProduct()->getThumbnail()) {
            $product = $simpleOption->getProduct();
        }

        return $this->url($product, $imageId);
    }
}
