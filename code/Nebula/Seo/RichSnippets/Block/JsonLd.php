<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Block;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Template;
use Nebula\Seo\RichSnippets\ViewModel\JsonLd as JsonLdViewModel;

/**
 * The JSON-LD block of a page whose types depend on admin-managed data (the home page's Organization
 * lists the locations). Its identities become the page's full page cache tags, so saving or deleting a
 * location purges the cached page (built in cache and Varnish alike) without a manual flush.
 */
class JsonLd extends Template implements IdentityInterface
{
    /**
     * @return list<string>
     */
    public function getIdentities(): array
    {
        $jsonLd = $this->getData('json_ld');

        return $jsonLd instanceof JsonLdViewModel ? $jsonLd->getIdentities($this->getData('schemas')) : [];
    }
}
