<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel\ConsentLog;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\CookieConsent\Model\ConsentLog;
use Nebula\CookieConsent\Model\ResourceModel\ConsentLog as ConsentLogResource;

/** Feeds the admin grid (view/adminhtml/grid/nebula_consent_log_listing.json). */
class Collection extends AbstractCollection
{
    protected $_idFieldName = 'log_id';

    protected function _construct(): void
    {
        $this->_init(ConsentLog::class, ConsentLogResource::class);
    }
}
