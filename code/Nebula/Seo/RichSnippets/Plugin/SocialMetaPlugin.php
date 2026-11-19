<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Config\Renderer;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\SocialMeta\PageDefaults;
use Nebula\Seo\RichSnippets\Model\SocialMeta\Tags;

/**
 * Open Graph and Twitter card tags on the home, CMS, category and product pages, as page metadata.
 *
 * Right before the head prints, so every module that sets its own og:* tags (an observer, a
 * controller) has run: only the tags still missing are added, never a second one. Metadata is keyed
 * by name, and Magento prints keys starting with "og:" as <meta property>, the rest as <meta name>.
 * Page metadata renders in <head> on any theme; NFT's layout strip does not touch it.
 */
class SocialMetaPlugin
{
    public function __construct(
        private readonly PageConfig $pageConfig,
        private readonly Http $request,
        private readonly Config $config,
        private readonly PageDefaults $pageDefaults,
        private readonly StoreDetailsInterface $storeDetails
    ) {
    }

    public function beforeRenderMetadata(Renderer $subject): void
    {
        $page = (string) $this->request->getFullActionName();
        if (!in_array($page, PageDefaults::PAGES, true) || !$this->config->isSocialMetaEnabled()) {
            return;
        }

        $tags = Tags::missing(
            $this->pageConfig->getMetadata(),
            $this->pageDefaults->forPage($page),
            $this->config->getTwitterSite() ?: Tags::twitterHandle($this->storeDetails->getSocialLinks()),
            $this->config->getTwitterCreator()
        );
        foreach ($tags as $name => $content) {
            $this->pageConfig->setMetadata($name, $content);
        }
    }

    public function afterRenderMetadata(Renderer $subject, string $result): string
    {
        return Tags::priceTagsAsProperty($result);
    }
}
