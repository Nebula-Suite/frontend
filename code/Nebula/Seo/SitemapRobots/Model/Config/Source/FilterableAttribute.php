<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Seo\SitemapRobots\Model\Robots\FilterableAttributes;

/**
 * The filterable product attributes for the Keep Indexable multiselect.
 */
class FilterableAttribute implements OptionSourceInterface
{
    public function __construct(
        private readonly FilterableAttributes $attributes
    ) {
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->attributes->labels() as $code => $label) {
            $options[] = ['value' => $code, 'label' => $label . ' (' . $code . ')'];
        }

        return $options;
    }
}
