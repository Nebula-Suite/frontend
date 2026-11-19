<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Magento\Backend\App\Action;

/**
 * Shared bits of the location admin controllers (Marketing > Rich Snippet Locations).
 */
abstract class AbstractLocation extends Action
{
    public const ADMIN_RESOURCE = 'Nebula_RichSnippets::locations';
    public const MENU_ID = 'Nebula_RichSnippets::locations';
    public const ID_PARAM = 'location_id';

    /** Where Save keeps a refused post, so the form shows what was typed. */
    public const PERSISTOR_KEY = 'nebula_richsnippets_location';

    /**
     * The ids a grid mass action posted.
     *
     * @return list<int>
     */
    protected function selectedIds(): array
    {
        $ids = $this->getRequest()->getParam('ids') ?? $this->getRequest()->getParam('selected');

        return is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids)))) : [];
    }
}
