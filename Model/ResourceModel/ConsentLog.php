<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class ConsentLog extends AbstractDb
{
    public const TABLE = 'nebula_consent_log';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'log_id');
    }
}
