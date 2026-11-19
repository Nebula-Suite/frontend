<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Controller;

use Magento\Framework\App\Action\Forward;
use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Url;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Controller\Router;
use Nebula\Seo\SitemapRobots\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RouterTest extends TestCase
{
    private function router(bool $enabled, string $urlKey, ?Forward $action = null): Router
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createStub(Config::class);
        $config->method('isHtmlSitemapEnabled')->willReturn($enabled);
        $config->method('getHtmlSitemapUrlKey')->willReturn($urlKey);
        $actionFactory = $this->createStub(ActionFactory::class);
        $actionFactory->method('create')->willReturn($action ?? $this->createStub(Forward::class));

        return new Router($actionFactory, $storeManager, $config);
    }

    private function request(string $pathInfo, ?string $moduleName = null): HttpRequest
    {
        $request = $this->getMockBuilder(HttpRequest::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getPathInfo', 'getModuleName'])
            ->getMock();
        $request->method('getPathInfo')->willReturn($pathInfo);
        $request->expects($this->once())->method('getModuleName')->willReturn($moduleName);

        return $request;
    }

    public function testForwardsTheUrlKeyToTheSitemapAction(): void
    {
        $forward = $this->createStub(Forward::class);
        $request = $this->request('/sitemap/');

        $this->assertSame($forward, $this->router(true, 'sitemap', $forward)->match($request));
        $this->assertSame(
            ['index', 'index', 'sitemap'],
            [
                $request->getControllerName(),
                $request->getActionName(),
                $request->getAlias(Url::REWRITE_REQUEST_PATH_ALIAS),
            ]
        );
    }

    /**
     * @return array<string, array{bool, string, string, ?string}>
     */
    public static function noMatch(): array
    {
        return [
            'page off' => [false, 'sitemap', '/sitemap', null],
            'other path' => [true, 'sitemap', '/sitemap.xml', null],
            'sub path' => [true, 'sitemap', '/sitemap/extra', null],
            'no url key' => [true, '', '/', null],
            'already forwarded' => [true, 'sitemap', '/sitemap', 'nebula_sitemap'],
        ];
    }

    #[DataProvider('noMatch')]
    public function testMatchesNothingElse(bool $enabled, string $urlKey, string $pathInfo, ?string $moduleName): void
    {
        $this->assertNull($this->router($enabled, $urlKey)->match($this->request($pathInfo, $moduleName)));
    }
}
