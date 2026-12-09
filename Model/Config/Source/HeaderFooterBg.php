<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Background style options for header and footer in Nebula Storefront theme.
 */
class HeaderFooterBg implements OptionSourceInterface
{
    public const BODY = 'body';
    public const SURFACE = 'surface';

    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::BODY, 'label' => __('Match Body (Default)')],
            ['value' => self::SURFACE, 'label' => __('Surface (Elevated)')],
        ];
    }
}
