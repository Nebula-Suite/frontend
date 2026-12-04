<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Ard\Controller;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\Ard\Model\Builder;
use Nebula\Seo\Controller\Ard\Index;
use Nebula\Seo\SitemapRobots\Model\Config;
use PHPUnit\Framework\TestCase;

class IndexTest extends TestCase
{
    /** @var array<string, string> */
    private array $headers = [];

    private ?string $contents = null;

    private bool $forwarded = false;

    private function execute(string $path, bool $enabled): void
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $scopeConfig->method('getValue')->willReturn('86400');

        $raw = $this->createMock(Raw::class);
        $raw->method('setHeader')->willReturnCallback(function (string $name, string $value) use ($raw): Raw {
            $this->headers[$name] = $value;
            return $raw;
        });
        $raw->method('setContents')->willReturnCallback(function (string $contents) use ($raw): Raw {
            $this->contents = $contents;
            return $raw;
        });

        $forward = $this->createMock(Forward::class);
        $forward->method('forward')->willReturnCallback(function () use ($forward): Forward {
            $this->forwarded = true;
            return $forward;
        });
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturnMap([
            [ResultFactory::TYPE_RAW, [], $raw],
            [ResultFactory::TYPE_FORWARD, [], $forward],
        ]);

        $builder = $this->createStub(Builder::class);
        $builder->method('build')->willReturn("{\"entries\":[]}\n");

        $request = $this->createStub(HttpRequest::class);
        $request->method('getPathInfo')->willReturn($path);

        (new Index(
            $request,
            $resultFactory,
            $storeManager,
            new Config($scopeConfig),
            $builder,
            $scopeConfig
        ))->execute();
    }

    public function testEnabledReturnsJsonWithoutLayout(): void
    {
        $this->execute('/.well-known/ard.json', true);

        self::assertFalse($this->forwarded);
        self::assertSame("{\"entries\":[]}\n", $this->contents);
        self::assertSame('application/json; charset=UTF-8', $this->headers['Content-Type']);
    }

    public function testEnabledIsCacheableWithItsTag(): void
    {
        $this->execute('/.well-known/ard.json', true);

        self::assertSame(Builder::CACHE_TAG, $this->headers['X-Magento-Tags']);
        self::assertSame('public, max-age=86400, s-maxage=86400', $this->headers['Cache-Control']);
    }

    public function testDisabledForwardsToNoroute(): void
    {
        $this->execute('/.well-known/ard.json', false);

        self::assertTrue($this->forwarded);
        self::assertNull($this->contents);
    }

    public function testStandardRouterPathForwardsToNoroute(): void
    {
        $this->execute('/nebula_sitemap/ard', true);

        self::assertTrue($this->forwarded);
        self::assertNull($this->contents);
    }
}
