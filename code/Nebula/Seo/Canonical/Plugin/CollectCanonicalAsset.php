<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Plugin;

use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\Seo\Canonical\Model\CanonicalManager;

/**
 * Turns a canonical page asset added by anyone else (Nebula Canonical & Hreflang, a layout file,
 * core) into a candidate, so it competes in the manager instead of printing a second tag.
 */
class CollectCanonicalAsset
{
    public function __construct(private readonly CanonicalManager $manager)
    {
    }

    /**
     * @param callable $proceed
     * @param array<string, mixed> $properties
     */
    public function aroundAddRemotePageAsset(
        PageConfig $subject,
        callable $proceed,
        $url,
        $contentType,
        array $properties = [],
        $name = null
    ): PageConfig {
        if ($contentType !== CanonicalManager::CONTENT_TYPE || $this->manager->isWriting()) {
            return $proceed($url, $contentType, $properties, $name);
        }

        $this->manager->offer((string) $url);

        return $subject;
    }
}
