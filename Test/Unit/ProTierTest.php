<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\Manager;
use Magento\Framework\Serialize\Serializer\Json;
use Nebula\StorefrontCore\Model\Edition;
use Nebula\StorefrontCore\Model\Edition\ProTier;
use Nebula\StorefrontCore\Model\Theme\FallbackDirs;
use Nebula\StorefrontCore\Model\Variant\Registry as VariantRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The tier list must name things that exist: a typo in it would leave a Pro setting unlocked in
 * Free admin without any error. Paths and variants live in the Pro packages, so nebula-pro checks
 * them against its system.xml files and the registry with Pro on; Free checks what it owns.
 */
final class ProTierTest extends TestCase
{
    private const PACKAGES = __DIR__ . '/../../..';

    public function testTheTierListNamesEachPathOnce(): void
    {
        $paths = array_merge(ProTier::CONFIG_PATHS, array_keys(ProTier::OPTIONS));

        self::assertSame($paths, array_values(array_unique($paths)));
    }

    public function testEveryProCategoryAttributeIsDeclaredInStorefrontCore(): void
    {
        $declared = [];
        foreach (['Model', 'ViewModel'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../' . $dir));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                preg_match_all("/const ATTRIBUTE\w* = '(\w+)'/", (string) file_get_contents($file->getPathname()), $m);
                array_push($declared, ...$m[1]);
            }
        }

        self::assertSame([], array_values(array_diff(ProTier::CATEGORY_ATTRIBUTES, $declared)));
    }

    public function testNoTypeDefaultsToAProVariant(): void
    {
        $registry = $this->freeRegistry();
        foreach (array_keys(ProTier::VARIANTS) as $type) {
            self::assertFalse((new ProTier())->isVariant($type, $registry->default($type)), $type);
        }
    }

    /**
     * @param string $method
     * @param list<string> $args
     * @param bool $expected
     * @return void
     */
    #[DataProvider('lookupProvider')]
    public function testLookups(string $method, array $args, bool $expected): void
    {
        self::assertSame($expected, (new ProTier())->{$method}(...$args));
    }

    /**
     * @return array<string,array{string,list<string>,bool}>
     */
    public static function lookupProvider(): array
    {
        return [
            'pro path' => ['isConfigPath', ['nebula_storefront/catalog/grid_promo'], true],
            'free path' => ['isConfigPath', ['nebula_storefront/catalog/card_badge_attribute'], false],
            'pro variant' => ['isVariant', ['header', 'centered'], true],
            'free variant' => ['isVariant', ['header', 'classic'], false],
            'pro key under another type' => ['isVariant', ['footer', 'centered'], false],
            'unknown type' => ['isVariant', ['nope', 'mega'], false],
            'pro category attribute' => ['isCategoryAttribute', ['nebula_menu_label'], true],
            'free category attribute' => ['isCategoryAttribute', ['nebula_subcategory_nav'], false],
            'pro option' => ['isOption', ['nebula_storefront/catalog/bundle_layout', 'b'], true],
            'free option' => ['isOption', ['nebula_storefront/catalog/bundle_layout', 'a'], false],
            'option of another path' => ['isOption', ['nebula_storefront/catalog/grid_promo', 'b'], false],
        ];
    }

    /**
     * @param bool $enabled
     * @return void
     */
    #[DataProvider('enablementProvider')]
    public function testEditionFollowsTheProModule(bool $enabled): void
    {
        $modules = $this->createMock(Manager::class);
        $modules->expects(self::once())->method('isEnabled')->with('Nebula_StorefrontPro')->willReturn($enabled);

        self::assertSame($enabled, (new Edition($modules))->isPro());
    }

    /**
     * @return array<string,array{bool}>
     */
    public static function enablementProvider(): array
    {
        return ['enabled' => [true], 'disabled' => [false]];
    }

    /**
     * The real registry over the Nebula Storefront theme alone, as a Free install has it.
     *
     * @return VariantRegistry
     */
    private function freeRegistry(): VariantRegistry
    {
        $dirs = $this->createStub(FallbackDirs::class);
        $dirs->method('dirs')->willReturn([(string) realpath(self::PACKAGES . '/magento2-theme-storefront')]);
        $dirs->method('fingerprint')->willReturn('');

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturn(false);

        return new VariantRegistry(
            $dirs,
            new File(),
            new Json(),
            $cache,
            $this->createStub(LoggerInterface::class),
            $this->createStub(ComponentRegistrarInterface::class),
            []
        );
    }
}
