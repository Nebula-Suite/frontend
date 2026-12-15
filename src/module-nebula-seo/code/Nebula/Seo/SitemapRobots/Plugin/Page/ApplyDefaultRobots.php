<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Plugin\Page;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\CurrentEntity;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsContext;
use Nebula\Seo\SitemapRobots\Model\Robots\RobotsPool;

/**
 * Gives the page the robots value from the robots pool, in place of the store default.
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
        private readonly RobotsPool $pool,
        private readonly CurrentEntity $currentEntity,
        private readonly HttpRequest $request,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function beforeGetRobots(PageConfig $subject): void
    {
        if (!empty($subject->getMetadata()[PageConfig::META_ROBOTS])) {
            return;
        }

        $entity = $this->currentEntity->get();
        $query = $this->request->getQueryValue();
        $robots = $this->pool->resolveContext(new RobotsContext(
            (int) $this->storeManager->getStore()->getId(),
            $entity[0] ?? null,
            $entity[1] ?? null,
            (string) $this->request->getFullActionName(),
            is_array($query) ? $query : []
        ));
        if ($robots !== null) {
            $subject->setRobots($robots);
        }
    }
}
