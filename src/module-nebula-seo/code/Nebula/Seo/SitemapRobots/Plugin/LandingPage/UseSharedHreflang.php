<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\LandingPage;

use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\Hreflang;
use Nebula\Seo\SitemapRobots\Model\Hreflang\LandingPageHeadAlternates;

/**
 * Landing page head alternates come from the shared hreflang seam instead of the landing page's
 * own model, so the head and the XML sitemap print one set (#25). The seam decides store scope,
 * hreflang codes and x-default, or Pro's language graph does when its bridge is installed.
 */
class UseSharedHreflang
{
    public function __construct(
        private readonly LandingPageHeadAlternates $alternates,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param Hreflang $subject
     * @param callable $proceed
     * @param LandingPageInterface $page
     * @return array<string, string>
     */
    public function aroundFor(Hreflang $subject, callable $proceed, LandingPageInterface $page): array
    {
        $pageId = (int) $page->getPageId();
        if ($pageId <= 0) {
            return $proceed($page);
        }

        return $this->alternates->for($pageId, (int) $this->storeManager->getStore()->getId());
    }
}
