<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Setup\Migration;

/**
 * The names the storefront modules carried before the storefront rename (nebula-frontend#175).
 *
 * Kept in one place, outside the reach of dev/rename-storefront-modules.sh, so a rerun of
 * that script cannot rewrite the old names the upgrade path has to look for.
 */
final class LegacyNames
{
    public const MODULES = [
        'Nebula_NftCore' => 'Nebula_StorefrontCore',
        'Nebula_NftPro' => 'Nebula_StorefrontPro',
        'Nebula_NftPromotionsCalendar' => 'Nebula_StorefrontPromotionsCalendar',
    ];

    public const NAMESPACE_SEGMENTS = [
        '\\NftCore\\' => '\\StorefrontCore\\',
        '\\NftPro\\' => '\\StorefrontPro\\',
        '\\NftPromotionsCalendar\\' => '\\StorefrontPromotionsCalendar\\',
    ];

    public const CONFIG_SECTION = 'nebula_nft';

    public const THEME_CODES = [
        'Nebula/Nft' => 'Nebula/Storefront',
        'Nebula/NftChild' => 'Nebula/StorefrontChild',
    ];

    /**
     * Old to new pairs for any stored text: class names (single or escaped backslashes) and module names.
     *
     * @return array<string, string>
     */
    public static function textPairs(): array
    {
        return self::NAMESPACE_SEGMENTS + self::MODULES;
    }

    /**
     * The class name a renamed data patch was recorded under in patch_list.
     *
     * @param string $class Current class name of the patch.
     * @return string
     */
    public static function patchAlias(string $class): string
    {
        return strtr($class, array_flip(self::NAMESPACE_SEGMENTS));
    }
}
