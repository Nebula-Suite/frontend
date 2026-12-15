<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use Magento\Framework\View\Design\ThemeInterface;

/**
 * Decides whether a theme is one of our storefront themes, directly or through its ancestors.
 */
class StorefrontThemeMatcher
{
    /**
     * @param array<string, bool|string> $themeCodes Theme code => enabled, for example `Nebula/Storefront` => true
     */
    public function __construct(
        private readonly array $themeCodes = []
    ) {
    }

    /**
     * Whether the theme or any ancestor is a configured storefront theme.
     *
     * @param ThemeInterface $theme
     * @return bool
     */
    public function matches(ThemeInterface $theme): bool
    {
        $codes = $this->getThemeCodes();
        $seen = [];
        $current = $theme;
        while ($current !== null) {
            $code = (string) $current->getCode();
            if (isset($codes[$code])) {
                return true;
            }
            // Guards against a corrupt theme table where a parent points back down the chain.
            $key = $code . '#' . (string) $current->getId();
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;
            $current = $current->getParentTheme();
        }

        return false;
    }

    /**
     * Theme codes from the root ancestor down to the theme itself, for layering theme scoped rules.
     *
     * @param ThemeInterface $theme
     * @return list<string>
     */
    public function getLineage(ThemeInterface $theme): array
    {
        $lineage = [];
        $seen = [];
        $current = $theme;
        while ($current !== null) {
            $code = (string) $current->getCode();
            $key = $code . '#' . (string) $current->getId();
            if (isset($seen[$key])) {
                break;
            }
            $seen[$key] = true;
            if ($code !== '') {
                array_unshift($lineage, $code);
            }
            $current = $current->getParentTheme();
        }

        return $lineage;
    }

    /**
     * The enabled theme codes.
     *
     * @return array<string, true>
     */
    public function getThemeCodes(): array
    {
        $codes = [];
        foreach ($this->themeCodes as $code => $enabled) {
            if (filter_var($enabled, FILTER_VALIDATE_BOOLEAN)) {
                $codes[(string) $code] = true;
            }
        }

        return $codes;
    }
}
