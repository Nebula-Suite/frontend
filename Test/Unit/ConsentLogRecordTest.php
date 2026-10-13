<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\CookieConsent\Controller\Log\Record;
use Nebula\CookieConsent\Model\Config;
use Nebula\CookieConsent\Model\Log\Payload;
use Nebula\CookieConsent\Model\Log\RateLimiter;
use Nebula\CookieConsent\Model\Log\Recorder;
use Nebula\CookieConsent\Model\Log\SameOrigin;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConsentLogRecordTest extends TestCase
{
    private const BODY = '{"id":"3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b","v":1,"pv":1,'
        . '"c":{"preferences":true,"statistics":false,"marketing":false}}';

    private Recorder&MockObject $recorder;
    private ?int $code = null;

    private function controller(bool $enabled = true, bool $allowed = true, string $body = self::BODY): Record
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
        $resultFactory = $this->createStub(ResultFactory::class);
        $resultFactory->method('create')->willReturn($raw);

        $config = $this->createStub(Config::class);
        $config->method('isEnabled')->willReturn($enabled);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn('3');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $limiter = $this->createStub(RateLimiter::class);
        $limiter->method('allow')->willReturn($allowed);
        $this->recorder = $this->createMock(Recorder::class);

        return new Record(
            $request,
            $resultFactory,
            $config,
            $storeManager,
            new Payload(),
            new SameOrigin(),
            $limiter,
            $this->recorder,
            $this->createStub(RemoteAddress::class)
        );
    }

    public function testASaveWritesOneRow(): void
    {
        $controller = $this->controller();
        $this->recorder->expects(self::once())->method('record')->with(
            [
                'consent_id' => '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b',
                'categories' => 'necessary,preferences',
                'schema_version' => 1,
                'policy_version' => 1,
            ],
            3
        );
        $controller->execute();
        self::assertSame(204, $this->code);
    }

    public function testMalformedBodyWritesNothing(): void
    {
        $controller = $this->controller(body: '{"id":"x"}');
        $this->recorder->expects(self::never())->method('record');
        $controller->execute();
        self::assertSame(400, $this->code);
    }

    public function testRateLimitedClientWritesNothing(): void
    {
        $controller = $this->controller(allowed: false);
        $this->recorder->expects(self::never())->method('record');
        $controller->execute();
        self::assertSame(429, $this->code);
    }

    public function testDisabledModuleWritesNothing(): void
    {
        $controller = $this->controller(enabled: false);
        $this->recorder->expects(self::never())->method('record');
        $controller->execute();
        self::assertSame(404, $this->code);
    }

    public function testCrossSiteRequestIsRefusedWith403(): void
    {
        $controller = $this->controller();
        $this->recorder->expects(self::never())->method('record');
        $request = $this->createStub(Http::class);
        $request->method('getHeader')->willReturnCallback(
            static fn (string $name) => ['Content-Type' => 'text/plain', 'Origin' => 'https://evil.test'][$name] ?? false
        );
        self::assertFalse($controller->validateForCsrf($request));
        self::assertInstanceOf(InvalidRequestException::class, $controller->createCsrfValidationException($request));
        self::assertSame(403, $this->code);
    }
}
