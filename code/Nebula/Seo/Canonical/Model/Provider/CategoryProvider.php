<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Model\Provider;

use Magento\Catalog\Model\Category;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Registry;
use Nebula\Seo\Canonical\Api\CanonicalCandidate;
use Nebula\Seo\Canonical\Api\CanonicalProviderInterface;

/**
 * The category URL. Page 2 and up keep their `p`, so page 2 is canonical to page 2 and not to
 * page 1. Every other parameter (filters, sorting) is dropped.
 */
class CategoryProvider implements CanonicalProviderInterface
{
    public function __construct(
        private readonly Http $request,
        private readonly Registry $registry
    ) {
    }

    public function getCandidate(): ?CanonicalCandidate
    {
        if ($this->request->getFullActionName() !== 'catalog_category_view') {
            return null;
        }
        $category = $this->registry->registry('current_category');
        if (!$category instanceof Category || !$category->getId()) {
            return null;
        }

        $url = $category->getUrl();
        $page = (int) $this->request->getParam('p');
        if ($page > 1) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'p=' . $page;
        }

        return new CanonicalCandidate($url);
    }
}
