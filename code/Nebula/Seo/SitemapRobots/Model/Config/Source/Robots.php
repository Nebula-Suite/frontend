<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Config\Source;

use Magento\Config\Model\Config\Source\Design\Robots as CoreRobots;
use Magento\Framework\Data\OptionSourceInterface;

/**
 * Core's four robots values, plus an empty first option that keeps the store default.
 */
class Robots implements OptionSourceInterface
{
    public function __construct(
        private readonly CoreRobots $coreRobots
    ) {
    }

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase|string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => '', 'label' => __('Use the store default')],
            ...$this->coreRobots->toOptionArray(),
        ];
    }
}
