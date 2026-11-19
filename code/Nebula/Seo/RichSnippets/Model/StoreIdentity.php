<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;

/**
 * The store's public name and home URL, shared by the WebSite and Organization nodes.
 */
class StoreIdentity
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly StoreDetailsInterface $storeDetails,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Config $config
    ) {
    }

    /**
     * The "Name in structured data" setting, else the store details name, else Magento's store
     * information name (for a store details source that has none), else the store view's frontend name.
     * The setting exists because the store information name also names the store in e-mails, so a brand
     * shop (Garnica) cannot change it for its snippets.
     */
    public function getName(): string
    {
        $name = $this->config->getOrganizationName();
        if ($name === '') {
            $name = trim($this->storeDetails->getName());
        }
        if ($name === '') {
            $name = trim((string) $this->scopeConfig->getValue(
                'general/store_information/name',
                ScopeInterface::SCOPE_STORE
            ));
        }
        if ($name === '') {
            /** @var Store $store */
            $store = $this->storeManager->getStore();
            $name = (string) $store->getFrontendName();
        }

        return $name;
    }

    public function getBaseUrl(): string
    {
        /** @var Store $store */
        $store = $this->storeManager->getStore();

        return (string) $store->getBaseUrl();
    }
}
