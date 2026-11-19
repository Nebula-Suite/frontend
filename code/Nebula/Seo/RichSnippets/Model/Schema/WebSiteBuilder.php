<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;

/**
 * WebSite with a SearchAction (the sitelinks search box) pointing at Nebula Find's result page.
 */
class WebSiteBuilder implements SchemaBuilderInterface
{
    public const SEARCH_PATH = 'catalogsearch/result/?q={search_term_string}';

    public function __construct(
        private readonly Config $config,
        private readonly StoreIdentity $storeIdentity
    ) {
    }

    public function build(): ?array
    {
        if (!$this->config->isWebsiteEnabled()) {
            return null;
        }

        $baseUrl = $this->storeIdentity->getBaseUrl();
        $node = [
            '@type' => 'WebSite',
            '@id' => $baseUrl . '#website',
            'name' => $this->storeIdentity->getName(),
            'url' => $baseUrl,
        ];

        if ($this->config->isSearchActionEnabled()) {
            $node['potentialAction'] = [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $baseUrl . self::SEARCH_PATH,
                ],
                'query-input' => 'required name=search_term_string',
            ];
        }

        return $node;
    }
}
