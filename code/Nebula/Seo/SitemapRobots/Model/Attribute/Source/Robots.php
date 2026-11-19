<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Nebula\Seo\SitemapRobots\Model\Config\Source\Robots as RobotsOptions;

/**
 * The options of the nebula_robots product and category attribute: core's four robots values,
 * plus an empty first option that keeps the page type default from the module settings.
 */
class Robots extends AbstractSource
{
    public function __construct(
        private readonly RobotsOptions $robotsOptions
    ) {
    }

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase|string}>
     */
    public function getAllOptions(): array
    {
        $options = $this->robotsOptions->toOptionArray();
        $options[0]['label'] = __('Use the default');

        return $options;
    }
}
