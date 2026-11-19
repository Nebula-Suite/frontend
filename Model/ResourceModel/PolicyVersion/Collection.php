<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel\PolicyVersion;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\CookieConsent\Model\PolicyVersion;
use Nebula\CookieConsent\Model\ResourceModel\PolicyVersion as PolicyVersionResource;

/** Feeds the admin grid (view/adminhtml/grid/nebula_consent_policy_listing.json). */
class Collection extends AbstractCollection
{
    protected $_idFieldName = 'policy_id';

    protected function _construct(): void
    {
        $this->_init(PolicyVersion::class, PolicyVersionResource::class);
    }
}
