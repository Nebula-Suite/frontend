<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * What one AI crawler gets in robots.txt, overriding its purpose default.
 */
class AiBotPolicy implements OptionSourceInterface
{
    public const FOLLOW = 'follow';
    public const ALLOW = 'allow';
    public const DISALLOW = 'disallow';

    /**
     * @return list<array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::FOLLOW, 'label' => __('Follow group')],
            ['value' => self::ALLOW, 'label' => __('Allow')],
            ['value' => self::DISALLOW, 'label' => __('Disallow')],
        ];
    }
}
