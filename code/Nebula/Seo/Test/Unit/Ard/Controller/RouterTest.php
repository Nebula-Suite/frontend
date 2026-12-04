<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Ard\Controller;

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Ard\Controller\Router;
use Nebula\Seo\Controller\Ard\Index;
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
            ->with('nebula_sitemap_robots/ard/enabled', 'store', 3)
            ->willReturn($enabled);

        $action = $this->createStub(ActionInterface::class);
        $actionFactory = $this->createMock(ActionFactory::class);
        $actionFactory->method('create')->with(Index::class)->willReturn($action);

        $request = $this->createStub(HttpRequest::class);
        $request->method('getPathInfo')->willReturn($path);

        return (new Router($actionFactory, $storeManager, new Config($scopeConfig)))->match($request);
    }

    public function testEnabledMatchesArdJson(): void
    {
        self::assertInstanceOf(ActionInterface::class, $this->match('/.well-known/ard.json', true));
    }

    public function testDisabledMatchesNothing(): void
    {
        self::assertNull($this->match('/.well-known/ard.json', false));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherPaths(): array
    {
        return [
            'legacy catalog' => ['/.well-known/ai-catalog.json'],
            'root file' => ['/ard.json'],
            'nested' => ['/nl/.well-known/ard.json'],
            'robots' => ['/robots.txt'],
        ];
    }

    #[DataProvider('otherPaths')]
    public function testOtherPathsMatchNothing(string $path): void
    {
        self::assertNull($this->match($path, true));
    }
}
