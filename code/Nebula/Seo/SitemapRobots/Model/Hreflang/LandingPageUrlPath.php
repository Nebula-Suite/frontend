<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Hreflang;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\StoreUrlKey;

/**
 * Request path of a landing page in one store view, or null when that view gets no alternate.
 *
 * Same gates as the landing page's own hreflang: the page renders there (enabled, assigned, inside
 * its campaign window) and is its own canonical. A canonical pointing elsewhere next to hreflang
 * sends conflicting signals, so such a page has no URL in any view and therefore no alternates.
 */
class LandingPageUrlPath
{
    private const NOT_SELF_CANONICAL = [LandingPageInterface::CANONICAL_NONE, LandingPageInterface::CANONICAL_CUSTOM];

    /** @var array<int, LandingPageInterface|null> */
    private array $pages = [];

    public function __construct(
        private readonly LandingPageRepositoryInterface $repository,
        private readonly PageAvailability $availability,
        private readonly StoreUrlKey $storeUrlKey
    ) {
    }

    /**
     * @param int $pageId
     * @param int $storeId
     * @return string|null
     */
    public function resolve(int $pageId, int $storeId): ?string
    {
        $page = $this->page($pageId);
        if (
            $page === null
            || in_array($page->getCanonicalMode(), self::NOT_SELF_CANONICAL, true)
            || !$this->availability->isAvailable($page, $storeId)
        ) {
            return null;
        }

        $path = $this->storeUrlKey->for($page, $storeId);

        return $path === '' ? null : $path;
    }

    /**
     * One load per page for all store views of an alternates set.
     *
     * @param int $pageId
     * @return LandingPageInterface|null
     */
    private function page(int $pageId): ?LandingPageInterface
    {
        if (!array_key_exists($pageId, $this->pages)) {
            try {
                $this->pages[$pageId] = $this->repository->getById($pageId);
            } catch (NoSuchEntityException) {
                $this->pages[$pageId] = null;
            }
        }

        return $this->pages[$pageId];
    }
}
