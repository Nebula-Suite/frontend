<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Which store views count as alternates: the current website only, or every website.
 */
class Scope implements OptionSourceInterface
{
    public const WEBSITE = 'website';
    public const GLOBAL = 'global';

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::WEBSITE, 'label' => __('Store views of the same website')],
            ['value' => self::GLOBAL, 'label' => __('All store views')],
        ];
    }
}
