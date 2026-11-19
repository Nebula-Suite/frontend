<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\RobotsTxt;

use Magento\Sitemap\Model\ResourceModel\Sitemap\CollectionFactory;
use Magento\Sitemap\Model\SitemapConfigReaderInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The "Sitemap:" URLs core Magento_Sitemap adds to a website's robots.txt.
 *
 * The same rule as Magento\Sitemap\Block\Robots, which can only read the current website; the
 * admin preview needs them for the website being configured.
 */
class SitemapLinks
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly SitemapConfigReaderInterface $sitemapConfigReader,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @return list<string>
     */
    public function forWebsite(int $websiteId): array
    {
        $storeIds = [];
        foreach ($this->storeManager->getWebsite($websiteId)->getStoreIds() as $storeId) {
            if ($this->sitemapConfigReader->getEnableSubmissionRobots((int) $storeId)) {
                $storeIds[] = (int) $storeId;
            }
        }
        if ($storeIds === []) {
            return [];
        }

        return $this->urls($storeIds);
    }

    /**
     * Every generated sitemap of one store view, whatever its robots.txt submission setting.
     *
     * @return list<string>
     */
    public function forStore(int $storeId): array
    {
        return $this->urls([$storeId]);
    }

    /**
     * @param list<int> $storeIds
     * @return list<string>
     */
    private function urls(array $storeIds): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addStoreFilter($storeIds);

        $urls = [];
        foreach ($collection as $sitemap) {
            $urls[] = $sitemap->getSitemapUrl($sitemap->getSitemapPath(), $sitemap->getSitemapFilename());
        }

        return array_values(array_unique($urls));
    }
}
