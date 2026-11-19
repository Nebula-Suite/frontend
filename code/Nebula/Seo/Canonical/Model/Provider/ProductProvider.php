<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Provider;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Registry;
use Nebula\Seo\Canonical\Api\CanonicalCandidate;
use Nebula\Seo\Canonical\Api\CanonicalProviderInterface;

/**
 * The product's own URL, without a category path, as core's product canonical does.
 */
class ProductProvider implements CanonicalProviderInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry
    ) {
    }

    public function getCandidate(): ?CanonicalCandidate
    {
        if ($this->request->getFullActionName() !== 'catalog_product_view') {
            return null;
        }
        $product = $this->registry->registry('current_product');
        if (!$product instanceof Product || !$product->getId()) {
            return null;
        }

        return new CanonicalCandidate($product->getUrlModel()->getUrl($product, ['_ignore_category' => true]));
    }
}
