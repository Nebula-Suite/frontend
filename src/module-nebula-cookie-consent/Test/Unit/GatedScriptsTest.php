<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\GatedScripts;
use Nebula\CookieConsent\ViewModel\GatedScripts as GatedScriptsViewModel;
use PHPUnit\Framework\TestCase;

class GatedScriptsTest extends TestCase
{
    public function testKeepsValidEntriesInSortOrderAndDropsTheRest(): void
    {
        $registry = new GatedScripts([
            'late' => ['category' => 'marketing', 'src' => 'https://ads.example.com/t.js', 'sortOrder' => 20],
            'early' => ['category' => 'statistics', 'src' => 'Vendor_Module::js/a.js', 'sortOrder' => 10],
            'off' => ['category' => 'statistics', 'src' => 'https://a.example.com/x.js', 'disabled' => true],
            'necessary' => ['category' => 'necessary', 'src' => 'https://a.example.com/x.js'],
            'http' => ['category' => 'statistics', 'src' => 'http://a.example.com/x.js'],
            'js' => ['category' => 'statistics', 'src' => 'javascript:alert(1)'],
            'traversal' => ['category' => 'statistics', 'src' => 'Vendor_Module::../../env.php'],
            'nosrc' => ['category' => 'statistics'],
            'scalar' => 'https://a.example.com/x.js',
        ]);

        self::assertSame(['early', 'late'], array_column($registry->getScripts(), 'name'));
    }

    public function testKeepsOnlyAllowedAttributes(): void
    {
        $registry = new GatedScripts([
            'a' => [
                'category' => 'statistics',
                'src' => 'https://a.example.com/x.js',
                'module' => true,
                'attributes' => [
                    'async' => true,
                    'defer' => false,
                    'crossorigin' => 'anonymous',
                    'onload' => 'alert(1)',
                    'integrity' => '',
                ],
            ],
        ]);

        $script = $registry->getScripts()[0];
        self::assertTrue($script['module']);
        self::assertSame(['async' => true, 'crossorigin' => 'anonymous'], $script['attributes']);
    }

    public function testViewModelRendersNothingWhileTheModuleIsOff(): void
    {
        self::assertSame([], $this->viewModel(false)->getScripts());
    }

    public function testViewModelResolvesAssetIdsToUrls(): void
    {
        $scripts = $this->viewModel(true)->getScripts();

        self::assertSame('https://shop.test/static/Vendor_Module/js/a.js', $scripts[0]['src']);
        self::assertSame('https://a.example.com/x.js', $scripts[1]['src']);
    }

    private function viewModel(bool $enabled): GatedScriptsViewModel
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $assets = $this->createStub(AssetRepository::class);
        $assets->method('getUrl')->willReturnCallback(
            static fn (string $id): string => 'https://shop.test/static/' . str_replace('::', '/', $id)
        );

        return new GatedScriptsViewModel(
            new GatedScripts([
                'a' => ['category' => 'statistics', 'src' => 'Vendor_Module::js/a.js'],
                'b' => ['category' => 'marketing', 'src' => 'https://a.example.com/x.js'],
            ]),
            new Config($scopeConfig),
            $assets
        );
    }
}
