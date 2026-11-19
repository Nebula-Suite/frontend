<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\Model\AbstractModel;

/** One published version of a store view's banner texts. Read-only in the admin. */
class PolicyVersion extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\PolicyVersion::class);
    }
}
