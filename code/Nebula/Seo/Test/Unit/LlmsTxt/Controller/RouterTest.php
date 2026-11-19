<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\LlmsTxt\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Controller\LlmsTxt\Index;
use Nebula\Seo\LlmsTxt\Controller\Router;
use Nebula\Seo\SitemapRobots\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    private function match(string $path, bool $enabled): ?ActionInterface
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')
            ->with('nebula_sitemap_robots/llms_txt/enabled', 'store', 3)
            ->willReturn($enabled);

        $action = $this->createStub(ActionInterface::class);
        $actionFactory = $this->createMock(ActionFactory::class);
        $actionFactory->method('create')->with(Index::class)->willReturn($action);

        $request = $this->createStub(HttpRequest::class);
        $request->method('getPathInfo')->willReturn($path);

        return (new Router($actionFactory, $storeManager, new Config($scopeConfig)))->match($request);
    }

    public function testEnabledMatchesLlmsTxt(): void
    {
        self::assertInstanceOf(ActionInterface::class, $this->match('/llms.txt', true));
    }

    public function testDisabledMatchesNothing(): void
    {
        self::assertNull($this->match('/llms.txt', false));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherPaths(): array
    {
        return [
            'full file' => ['/llms-full.txt'],
            'markdown page' => ['/llms.txt.md'],
            'nested' => ['/nl/llms.txt'],
            'robots' => ['/robots.txt'],
        ];
    }

    #[DataProvider('otherPaths')]
    public function testOtherPathsMatchNothing(string $path): void
    {
        self::assertNull($this->match($path, true));
    }
}
