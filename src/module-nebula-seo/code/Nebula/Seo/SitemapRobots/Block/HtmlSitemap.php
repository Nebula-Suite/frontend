<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Block;

use Magento\Catalog\Model\Category;
use Magento\Cms\Model\Page;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\LinkProvider;

/**
 * The HTML sitemap list. A block rather than a view model only for the cache tags: saving a listed
 * category or page clears the cached page.
 */
class HtmlSitemap extends Template implements IdentityInterface
{
    /** @var list<array{id: int, name: string, url: string, children: list<mixed>}>|null */
    private ?array $categories = null;

    /** @var list<array{id: int, title: string, url: string}>|null */
    private ?array $pages = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Template\Context $context,
        private readonly LinkProvider $linkProvider,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @return list<array{id: int, name: string, url: string, children: list<mixed>}>
     */
    public function getCategories(): array
    {
        return $this->categories ??= $this->linkProvider->getCategories();
    }

    /**
     * @return list<array{id: int, title: string, url: string}>
     */
    public function getPages(): array
    {
        return $this->pages ??= $this->linkProvider->getPages();
    }

    /**
     * @return list<string>
     */
    public function getIdentities(): array
    {
        $tags = [Category::CACHE_TAG, Page::CACHE_TAG];
        $walk = function (array $nodes) use (&$walk, &$tags): void {
            foreach ($nodes as $node) {
                $tags[] = Category::CACHE_TAG . '_' . $node['id'];
                $walk($node['children']);
            }
        };
        $walk($this->getCategories());
        foreach ($this->getPages() as $page) {
            $tags[] = Page::CACHE_TAG . '_' . $page['id'];
        }

        return $tags;
    }
}
