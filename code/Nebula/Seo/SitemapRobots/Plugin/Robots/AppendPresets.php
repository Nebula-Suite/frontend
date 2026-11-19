<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Robots;

use Magento\Robots\Model\Robots;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\RobotsTxt\Presets;

/**
 * Appends the website's enabled robots.txt presets to the core custom instructions. Core
 * Magento_Sitemap still adds the "Sitemap:" lines after them.
 */
class AppendPresets
{
    public function __construct(
        private readonly Presets $presets,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function afterGetData(Robots $subject, ?string $result): string
    {
        return $this->presets->compose((string) $result, (int) $this->storeManager->getWebsite()->getId());
    }
}
