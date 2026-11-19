<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Plugin;

/**
 * Keeps core's canonical tags off whatever catalog/seo/product_canonical_tag and
 * catalog/seo/category_canonical_tag say, so core never prints a second tag next to the manager's.
 * One class for both helpers (Magento\Catalog\Helper\Product and \Category).
 */
class DisableCoreCanonical
{
    /**
     * @param mixed $result
     */
    public function afterCanUseCanonicalTag(object $subject, $result): bool
    {
        return false;
    }
}
