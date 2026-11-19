<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Model\AbstractModel;
use Nebula\Seo\RichSnippets\Model\ResourceModel\Location as LocationResource;

/**
 * One business location (`nebula_richsnippets_location`). `store_ids` carries its store views (0 is all).
 *
 * Saving or deleting one dispatches `clean_cache_by_tags` (AbstractModel), and the full page cache
 * drops every page tagged CACHE_TAG: the home page carries it through Block\JsonLd, so a change reaches
 * the cached Organization without a manual flush.
 */
class Location extends AbstractModel implements IdentityInterface
{
    public const CACHE_TAG = 'nebula_rs_loc';

    /**
     * @var string
     */
    protected $_eventPrefix = 'nebula_richsnippets_location';

    /**
     * @var string
     */
    protected $_cacheTag = self::CACHE_TAG;

    protected function _construct(): void
    {
        $this->_init(LocationResource::class);
    }

    /**
     * @return list<string>
     */
    public function getIdentities(): array
    {
        $identities = [self::CACHE_TAG];
        if ($this->getId()) {
            $identities[] = self::CACHE_TAG . '_' . $this->getId();
        }

        return $identities;
    }
}
