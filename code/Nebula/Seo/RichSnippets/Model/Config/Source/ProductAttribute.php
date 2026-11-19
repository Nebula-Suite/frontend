<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Config\Source;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;
use Nebula\Seo\RichSnippets\Model\Config;

/**
 * Product attributes that hold a single text value, for the description, brand, GTIN, MPN, model,
 * colour, material and dimension settings.
 * Leads with "use the value one level up" (empty) and "none".
 */
class ProductAttribute implements OptionSourceInterface
{
    private const INPUTS = ['text', 'textarea', 'select', 'boolean', 'weight'];

    /** @var list<array{value: string, label: string}>|null */
    private ?array $options = null;

    public function __construct(
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        if ($this->options !== null) {
            return $this->options;
        }

        $attributes = [];
        $collection = $this->collectionFactory->create()
            ->addFieldToFilter('frontend_input', ['in' => self::INPUTS])
            ->setOrder('frontend_label', 'ASC');
        foreach ($collection as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            $label = trim((string) $attribute->getFrontendLabel());
            $attributes[] = [
                'value' => $code,
                'label' => $label === '' ? $code : sprintf('%s (%s)', $label, $code),
            ];
        }

        return $this->options = [
            ['value' => '', 'label' => (string) __('Use the value one level up')],
            ['value' => Config::ATTRIBUTE_NONE, 'label' => (string) __('None')],
            ...$attributes,
        ];
    }
}
