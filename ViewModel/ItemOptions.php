<?php

declare(strict_types=1);

namespace Nebula\Checkout\ViewModel;

use Magento\Catalog\Helper\Product\ConfigurationPool;
use Magento\Catalog\Model\Product\Configuration\Item\ItemInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The chosen options of a line (variant, custom options, bundle choices, downloadable links) as
 * label/value text, for summaries that list items.
 *
 * Asks core's configuration helper for the item's type, the same source the cart section uses.
 * Each option becomes plain text through OptionText::line(), so the template only has to escape.
 */
class ItemOptions implements ArgumentInterface
{
    public function __construct(
        private readonly ConfigurationPool $configurationPool
    ) {
    }

    /**
     * @param ItemInterface $item
     * @return list<array{label: string, value: string}>
     */
    public function lines(ItemInterface $item): array
    {
        $helper = $this->configurationPool->getByProductType((string) $item->getProduct()->getTypeId());
        $options = $helper->getOptions($item);

        $lines = [];
        foreach ($options as $option) {
            $lines[] = OptionText::line($option);
        }

        return $lines;
    }
}
