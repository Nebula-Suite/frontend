<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model;

use Magento\Framework\Model\AbstractModel;

/** One queued cookie name. The grid reads rows; Model\UnknownCookies writes them. */
class UnknownCookie extends AbstractModel
{
    protected function _construct(): void
    {
        $this->_init(ResourceModel\UnknownCookie::class);
    }
}
