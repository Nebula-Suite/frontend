<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\Model\AbstractModel;

/** One saved choice in the consent log. Read-only in the admin; rows come from the endpoint. */
class ConsentLog extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\ConsentLog::class);
    }
}
