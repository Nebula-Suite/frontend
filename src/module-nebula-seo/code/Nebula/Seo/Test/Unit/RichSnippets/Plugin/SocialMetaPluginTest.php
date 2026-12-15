<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Config\Renderer;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\SocialMeta\PageDefaults;
use Nebula\Seo\RichSnippets\Plugin\SocialMetaPlugin;
use PHPUnit\Framework\TestCase;

class SocialMetaPluginTest extends TestCase
{
    /** @var array<string, string> */
    private array $set = [];

    /**
     * Runs the plugin on a product page with no tags printed yet and returns the twitter:site it added.
     *
     * @param string $configured The twitter_site setting, after Tags::handle().
     * @param list<string> $socials Store Information social links.
     * @return string|null
     */
    private function twitterSite(string $configured, array $socials): ?string
    {
        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getMetadata')->willReturn([]);
        $pageConfig->method('setMetadata')->willReturnCallback(function (string $name, string $content): void {
            $this->set[$name] = $content;
        });

        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn('catalog_product_view');

        $config = $this->createStub(Config::class);
        $config->method('isSocialMetaEnabled')->willReturn(true);
        $config->method('getTwitterSite')->willReturn($configured);
        $config->method('getTwitterCreator')->willReturn('');

        $defaults = $this->createStub(PageDefaults::class);
        $defaults->method('forPage')->willReturn(['og:title' => 'Duraply']);

        $store = $this->createStub(StoreDetailsInterface::class);
        $store->method('getSocialLinks')->willReturn($socials);

        (new SocialMetaPlugin($pageConfig, $request, $config, $defaults, $store))
            ->beforeRenderMetadata($this->createStub(Renderer::class));

        return $this->set['twitter:site'] ?? null;
    }

    public function testEmptySettingFallsBackToTheXSocialLink(): void
    {
        $this->assertSame('@garnica', $this->twitterSite('', ['https://www.facebook.com/garnica', 'https://x.com/garnica']));
    }

    public function testSettingWinsOverTheXSocialLink(): void
    {
        $this->assertSame('@myshop', $this->twitterSite('@myshop', ['https://x.com/garnica']));
    }

    public function testNoSettingAndNoXSocialLinkPrintsNoSite(): void
    {
        $this->assertNull($this->twitterSite('', ['https://www.facebook.com/garnica']));
    }
}
