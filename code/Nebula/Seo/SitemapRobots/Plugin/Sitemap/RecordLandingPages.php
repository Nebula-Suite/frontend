<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Sitemap;

use Magento\Sitemap\Model\ItemProvider\ItemProviderInterface;
use Magento\Sitemap\Model\SitemapItemInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewrite;
use Nebula\Seo\SitemapRobots\Api\HreflangAlternatesProviderInterface as Provider;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;

/**
 * Records the landing page behind every landing page URL in the XML sitemap, so its row gets the
 * same alternates as the page head. The landing page item provider hands core only a URL key; the
 * page's own url_rewrite maps it back to the page.
 *
 * Declared on the landing page item provider. The standard method asks it through the composite, the
 * batch method through the landing page module's BatchStoreUrl.
 */
class RecordLandingPages
{
    private const REWRITE_ENTITY_TYPE = 'nebula-landing-page';

    public function __construct(
        private readonly Config $config,
        private readonly EntityIndex $index,
        private readonly UrlFinderInterface $urlFinder
    ) {
    }

    /**
     * @param ItemProviderInterface $subject
     * @param SitemapItemInterface[] $result
     * @param int|string $storeId
     * @return SitemapItemInterface[]
     */
    public function afterGetItems(ItemProviderInterface $subject, array $result, $storeId): array
    {
        $storeId = (int) $storeId;
        if ($result === [] || !$this->config->isEnabled($storeId)) {
            return $result;
        }

        foreach ($result as $item) {
            $url = (string) $item->getUrl();
            $rewrite = $this->urlFinder->findOneByData([
                UrlRewrite::ENTITY_TYPE => self::REWRITE_ENTITY_TYPE,
                UrlRewrite::REQUEST_PATH => $url,
                UrlRewrite::STORE_ID => $storeId,
            ]);
            if ($rewrite !== null) {
                $this->index->add($storeId, $url, Provider::ENTITY_LANDING_PAGE, (int) $rewrite->getEntityId());
            }
        }

        return $result;
    }
}
