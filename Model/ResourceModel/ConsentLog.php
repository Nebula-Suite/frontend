<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel;

use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class ConsentLog extends AbstractDb
{
    public const TABLE = 'nebula_consent_log';
    /** Owner decision 5: no column whose name matches this, in free or in any module extending the log. */
    public const PERSONAL_DATA_PATTERN = '/ip|addr|agent|ua$|customer|email|user|session|fingerprint|device|host/i';

    protected function _construct(): void
    {
        $this->_init(self::TABLE, 'log_id');
    }
}
