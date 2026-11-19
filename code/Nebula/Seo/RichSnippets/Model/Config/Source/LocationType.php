<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Seo\RichSnippets\Model\LocationData;

/**
 * A location's schema.org type: LocalBusiness (empty) or one of its subtypes.
 */
class LocationType implements OptionSourceInterface
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [['value' => '', 'label' => (string) __('LocalBusiness (default)')]];
        foreach (LocationData::BUSINESS_TYPES as $type) {
            $options[] = ['value' => $type, 'label' => $type];
        }

        return $options;
    }
}
