<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model;

use Magento\Framework\App\ObjectManager;
use Magento\Sitemap\Model\Sitemap as CoreSitemap;
use Nebula\Seo\SitemapRobots\Model\Sitemap\EntityIndex;
use Nebula\Seo\SitemapRobots\Model\Sitemap\HreflangLinks;
use Nebula\Seo\SitemapRobots\Model\Sitemap\Status;

/**
 * Core sitemap with hreflang alternates per `<url>`.
 *
 * A preference, because the row and the urlset header are built in protected methods that a
 * plugin cannot reach. Everything else (items, splitting, index file, robots.txt) stays core's.
 * The extra collaborators are fetched lazily so the long core constructor is left untouched.
 */
class Sitemap extends CoreSitemap
{
    private ?HreflangLinks $hreflangLinks = null;

    private int $urlCount = 0;

    /**
     * Every generation path (admin button, grid row action, cron, CLI) ends here, so the grid's
     * status is recorded once, whoever started the run.
     *
     * @inheritDoc
     */
    public function generateXml()
    {
        try {
            $result = parent::generateXml();
        } catch (\Throwable $e) {
            $this->status()->recordError((int) $this->getId(), $e->getMessage());
            throw $e;
        }

        $this->status()->recordSuccess(
            (int) $this->getId(),
            $this->urlCount,
            $this->hreflangLinks()->isEnabled((int) $this->getStoreId())
        );

        return $result;
    }

    /**
     * @inheritDoc
     */
    protected function _initSitemapItems()
    {
        $storeId = (int) $this->getStoreId();
        $this->entityIndex()->reset($storeId);
        $this->urlCount = 0;

        parent::_initSitemapItems();

        if ($this->hreflangLinks()->isEnabled($storeId)) {
            $this->_tags[self::TYPE_URL][self::OPEN_TAG_KEY] = str_replace(
                '<urlset ',
                '<urlset xmlns:xhtml="' . HreflangLinks::XHTML_NAMESPACE . '" ',
                $this->_tags[self::TYPE_URL][self::OPEN_TAG_KEY]
            );
        }
    }

    /**
     * @inheritDoc
     */
    protected function _getSitemapRow($url, $lastmod = null, $changefreq = null, $priority = null, $images = null)
    {
        $row = parent::_getSitemapRow($url, $lastmod, $changefreq, $priority, $images);

        $this->urlCount++;

        $storeId = (int) $this->getStoreId();
        if (!$this->hreflangLinks()->isEnabled($storeId)) {
            return $row;
        }

        $links = $this->hreflangLinks()->render($storeId, (string) $url);

        return $links === '' ? $row : substr($row, 0, -strlen('</url>')) . $links . '</url>';
    }

    private function hreflangLinks(): HreflangLinks
    {
        return $this->hreflangLinks ??= ObjectManager::getInstance()->get(HreflangLinks::class);
    }

    private function status(): Status
    {
        return ObjectManager::getInstance()->get(Status::class);
    }

    private function entityIndex(): EntityIndex
    {
        return ObjectManager::getInstance()->get(EntityIndex::class);
    }
}
