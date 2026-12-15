<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Plugin;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Config\Renderer;
use Nebula\Seo\Canonical\Model\Hreflang\HeadAlternates;

/**
 * Writes the hreflang alternates right before the head assets print, once the current entity is
 * known.
 */
class WriteHreflangAssets
{
    public function __construct(
        private readonly HeadAlternates $alternates,
        private readonly PageConfig $pageConfig
    ) {
    }

    /**
     * @param Renderer $subject
     * @return void
     */
    public function beforeRenderAssets(Renderer $subject): void
    {
        $this->alternates->apply($this->pageConfig);
    }
}
