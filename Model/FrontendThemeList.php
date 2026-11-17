<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use Magento\Framework\App\Area;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;

/**
 * The registered frontend themes, each flagged with whether the layout strip applies to it.
 */
class FrontendThemeList
{
    /**
     * @param CollectionFactory $collectionFactory
     * @param StorefrontThemeMatcher $matcher
     */
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly StorefrontThemeMatcher $matcher
    ) {
    }

    /**
     * List frontend themes keyed by theme code.
     *
     * @return array<string, array{theme: ThemeInterface, qualifies: bool}>
     */
    public function getThemes(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addAreaFilter(Area::AREA_FRONTEND);

        $themes = [];
        foreach ($collection as $theme) {
            if (!$theme instanceof ThemeInterface) {
                continue;
            }
            $themes[(string) $theme->getCode()] = [
                'theme' => $theme,
                'qualifies' => $this->matcher->matches($theme),
            ];
        }
        ksort($themes);

        return $themes;
    }
}
