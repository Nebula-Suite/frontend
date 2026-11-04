<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;

/**
 * The parent rule (owner, 2026-11-01): a review on a variant belongs to its configurable parent.
 */
class ParentProduct
{
    public function __construct(
        private readonly Configurable $configurable
    ) {
    }

    /**
     * The configurable parent of $productId, or $productId itself when it has none. A child in more
     * than one configurable maps to the lowest parent id, so the result is stable.
     */
    public function resolve(int $productId): int
    {
        $parents = array_map('intval', $this->configurable->getParentIdsByChild($productId));
        if ($parents === []) {
            return $productId;
        }
        sort($parents);

        return $parents[0];
    }

    /**
     * $productId plus every child it has as a configurable, for order lookups.
     *
     * @return list<int>
     */
    public function withChildren(int $productId): array
    {
        $ids = [$productId];
        foreach ($this->configurable->getChildrenIds($productId) as $group) {
            foreach ($group as $childId) {
                $ids[] = (int) $childId;
            }
        }

        return array_values(array_unique($ids));
    }
}
