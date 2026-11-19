<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

use Magento\Framework\Model\AbstractModel;

/**
 * One row of the review request queue. The grid reads rows; ResourceModel\RequestQueue writes them.
 */
class QueuedRequest extends AbstractModel
{
    /**
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(ResourceModel\QueuedRequest::class);
    }
}
