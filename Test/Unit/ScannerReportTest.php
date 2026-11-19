<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Controller\Scanner\Report;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Log\SameOrigin;
use Nebula\CookieConsent\Model\ScannerConfig;
use Nebula\CookieConsent\Model\UnknownCookies;
use PHPUnit\Framework\TestCase;

class ScannerReportTest extends TestCase
{
    private int $code = 0;

    /** @var list<array{0: int, 1: array<mixed>}> */
    private array $reports = [];

    private function controller(string $body, bool $module = true, bool $scanner = true, bool $sameOrigin = true): Report
    {
        $request = $this->createStub(Http::class);
        $request->method('getContent')->willReturn($body);

        $raw = $this->createStub(Raw::class);
        $raw->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($raw) {
            $this->code = $code;

            return $raw;
        });
        $raw->method('setHeader')->willReturnSelf();
        $raw->method('setContents')->willReturnSelf();
        $factory = $this->createStub(ResultFactory::class);
        $factory->method('create')->willReturn($raw);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(4);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($module);
        $scannerConfig = $this->createStub(ScannerConfig::class);
        $scannerConfig->method('isEnabled')->willReturn($scanner);
        $origin = $this->createStub(SameOrigin::class);
        $origin->method('isSameOrigin')->willReturn($sameOrigin);
        $unknown = $this->createStub(UnknownCookies::class);
        $unknown->method('report')->willReturnCallback(function (int $storeId, array $names): int {
            $this->reports[] = [$storeId, $names];

            return 0;
        });

        return new Report($request, $factory, $storeManager, $config, $scannerConfig, $origin, $unknown);
    }

    public function testAcceptsANameList(): void
    {
        $this->controller('{"names":["_x","_y"]}')->execute();

        self::assertSame(202, $this->code);
        self::assertSame([[4, ['_x', '_y']]], $this->reports);
    }

    public function testRejectsMalformedAndOversizedBodies(): void
    {
        foreach (['', '{', '{"names":"x"}', '[]', '{"names":["' . str_repeat('a', Report::MAX_BODY_BYTES) . '"]}'] as $body) {
            $this->controller($body)->execute();
            self::assertSame(400, $this->code, $body === '' ? 'empty' : substr($body, 0, 20));
        }
        self::assertSame([], $this->reports);
    }

    public function testIsGoneWhileTheModuleOrTheScannerIsOff(): void
    {
        $this->controller('{"names":["x"]}', module: false)->execute();
        self::assertSame(404, $this->code);
        $this->controller('{"names":["x"]}', scanner: false)->execute();
        self::assertSame(404, $this->code);
        self::assertSame([], $this->reports);
    }

    public function testCrossSitePostsFailTheCsrfCheck(): void
    {
        $request = $this->createStub(Http::class);

        self::assertFalse($this->controller('', sameOrigin: false)->validateForCsrf($request));
        self::assertTrue($this->controller('')->validateForCsrf($request));
    }
}
