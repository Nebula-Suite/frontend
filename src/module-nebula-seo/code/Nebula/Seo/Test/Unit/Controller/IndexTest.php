<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Controller;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Page\Title;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Controller\Index\Index;
use Nebula\Seo\SitemapRobots\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IndexTest extends TestCase
{
    /** The standard router sets the alias to the raw path on a direct /nebula_sitemap request. */
    #[DataProvider('cases')]
    public function testOnlyTheUrlKeyAliasRendersThePage(bool $enabled, ?string $alias, bool $renders): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $config = $this->createStub(Config::class);
        $config->method('isHtmlSitemapEnabled')->willReturn($enabled);
        $config->method('getHtmlSitemapUrlKey')->willReturn('sitemap');
        $request = $this->createStub(HttpRequest::class);
        $request->method('getAlias')->willReturn($alias);

        $title = $this->createStub(Title::class);
        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getTitle')->willReturn($title);
        $page = $this->createStub(Page::class);
        $page->method('getConfig')->willReturn($pageConfig);
        $pageFactory = $this->createStub(PageFactory::class);
        $pageFactory->method('create')->willReturn($page);

        $forward = $this->createMock(Forward::class);
        $forward->expects($renders ? $this->never() : $this->once())->method('forward')->with('noroute')->willReturnSelf();
        $forwardFactory = $this->createStub(ForwardFactory::class);
        $forwardFactory->method('create')->willReturn($forward);

        $result = (new Index($request, $pageFactory, $forwardFactory, $storeManager, $config))->execute();

        $this->assertSame($renders ? $page : $forward, $result);
    }

    public static function cases(): array
    {
        return [
            'through the router' => [true, 'sitemap', true],
            'direct /nebula_sitemap' => [true, 'nebula_sitemap', false],
            'no alias' => [true, null, false],
            'page off' => [false, 'sitemap', false],
        ];
    }
}
