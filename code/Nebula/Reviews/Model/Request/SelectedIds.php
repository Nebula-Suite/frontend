<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

/**
 * Normalises the selection a grid mass action posts.
 */
class SelectedIds
{
    /**
     * @param mixed $posted the posted selection
     * @return list<int> positive, unique ids
     */
    public static function from(mixed $posted): array
    {
        return array_values(array_unique(array_filter(
            array_map('intval', is_array($posted) ? $posted : []),
            static fn (int $id): bool => $id > 0
        )));
    }
}
