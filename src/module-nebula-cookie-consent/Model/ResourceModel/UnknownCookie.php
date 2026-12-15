<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Nebula\CookieConsent\Model\UnknownCookies;

class UnknownCookie extends AbstractDb
{
    protected function _construct(): void
    {
        $this->_init(UnknownCookies::TABLE, 'entity_id');
    }
}
