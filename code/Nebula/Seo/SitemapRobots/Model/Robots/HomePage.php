<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use Magento\Cms\Model\ResourceModel\Page as PageResource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * The CMS page a store view has configured as its home page, which is not always the page the home
 * route renders: a running skin campaign renders its own page at "/".
 */
class HomePage
{
    /** @var array<int, int> */
    private array $pageIds = [];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PageResource $pageResource
    ) {
    }

    /**
     * @param int $storeId
     * @return int Page id of the configured home page, or 0 when it has none.
     */
    public function pageId(int $storeId): int
    {
        if (!isset($this->pageIds[$storeId])) {
            $value = (string) $this->scopeConfig->getValue(
                'web/default/cms_home_page',
                ScopeInterface::SCOPE_STORE,
                $storeId
            );
            $identifier = explode('|', $value)[0];
            $this->pageIds[$storeId] = $identifier === ''
                ? 0
                : (int) $this->pageResource->checkIdentifier($identifier, $storeId);
        }

        return $this->pageIds[$storeId];
    }
}
