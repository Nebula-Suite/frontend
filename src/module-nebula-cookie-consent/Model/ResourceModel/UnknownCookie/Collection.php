<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\ResourceModel\UnknownCookie;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Nebula\CookieConsent\Model\ResourceModel\UnknownCookie as UnknownCookieResource;
use Nebula\CookieConsent\Model\UnknownCookie;

/** Feeds the admin grid (view/adminhtml/grid/nebula_cookie_consent_unknown_cookie_listing.json). */
class Collection extends AbstractCollection
{
    protected $_idFieldName = 'entity_id';

    protected function _construct(): void
    {
        $this->_init(UnknownCookie::class, UnknownCookieResource::class);
    }
}
