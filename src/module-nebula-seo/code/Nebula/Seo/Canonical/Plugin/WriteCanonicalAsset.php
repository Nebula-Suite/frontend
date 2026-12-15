<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Plugin;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Config\Renderer;
use Nebula\Seo\Canonical\Model\CanonicalManager;

/**
 * Writes the canonical right before the head assets print, after the layout and every observer
 * have had their say.
 */
class WriteCanonicalAsset
{
    public function __construct(
        private readonly CanonicalManager $manager,
        private readonly PageConfig $pageConfig
    ) {
    }

    public function beforeRenderAssets(Renderer $subject): void
    {
        $this->manager->apply($this->pageConfig);
    }
}
