<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Page;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Api\RobotsMetaResolverInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;

/**
 * Gives a product, category or CMS page the robots value from the robots seam, in place of the
 * store default.
 *
 * Core's getRobots() falls back to design/search_engine_robots/default_robots when nothing set
 * robots on the page. This plugin fills that gap first, and only that gap: anything that set robots
 * itself keeps it, such as a <meta name="robots"> in layout XML, Find Pro's filtered category rule
 * or NFT's noindex on 404 pages. The head renderer calls getRobots() after the layout is built, so
 * reading the metadata here builds nothing early.
 */
class ApplyDefaultRobots
{
    public function __construct(
        private readonly Config $config,
        private readonly RobotsMetaResolverInterface $resolver,
        private readonly CurrentEntity $currentEntity,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function beforeGetRobots(PageConfig $subject): void
    {
        $entity = $this->currentEntity->get();
        if ($entity === null || !empty($subject->getMetadata()[PageConfig::META_ROBOTS])) {
            return;
        }

        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isEnabled($storeId)) {
            return;
        }

        $robots = $this->resolver->resolve($entity[0], $entity[1], $storeId);
        if ($robots !== null) {
            $subject->setRobots($robots);
        }
    }
}
