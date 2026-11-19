<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\Controller\Adminhtml\Location;

use Nebula\Seo\RichSnippets\Model\Location;

class MassDelete extends AbstractMassAction
{
    protected function apply(Location $location): void
    {
        $this->resource->delete($location);
    }

    protected function successMessage(int $count): string
    {
        return (string) __('%1 location(s) deleted.', $count);
    }
}
