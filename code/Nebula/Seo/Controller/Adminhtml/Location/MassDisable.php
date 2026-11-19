<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Nebula\Seo\RichSnippets\Model\Location;

class MassDisable extends AbstractMassAction
{
    protected function apply(Location $location): void
    {
        $location->setData('is_active', 0);
        $this->resource->save($location);
    }

    protected function successMessage(int $count): string
    {
        return (string) __('%1 location(s) disabled.', $count);
    }
}
