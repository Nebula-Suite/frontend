<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\DeploymentConfig;
use Nebula\CookieConsent\Model\Log\RateLimiter;
use PHPUnit\Framework\TestCase;

class ConsentLogRateLimiterTest extends TestCase
{
    /** @var array<string, string> */
    private array $store = [];

    private function limiter(): RateLimiter
    {
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(fn (string $key) => $this->store[$key] ?? false);
        $cache->method('save')->willReturnCallback(function (string $data, string $key): bool {
            $this->store[$key] = $data;

            return true;
        });
        $deploymentConfig = $this->createStub(DeploymentConfig::class);
        $deploymentConfig->method('get')->willReturn('secret');

        return new RateLimiter($cache, $deploymentConfig);
    }

    public function testRefusesAClientOverTheLimit(): void
    {
        $limiter = $this->limiter();
        $now = 1_760_000_000;
        for ($i = 0; $i < RateLimiter::LIMIT; $i++) {
            self::assertTrue($limiter->allow('203.0.113.7', $now));
        }
        self::assertFalse($limiter->allow('203.0.113.7', $now));
        self::assertTrue($limiter->allow('203.0.113.8', $now), 'Another client has its own budget.');
        self::assertTrue($limiter->allow('203.0.113.7', $now + RateLimiter::WINDOW_SECONDS), 'The next window starts afresh.');
    }

    public function testTheCacheNeverHoldsTheAddressInClear(): void
    {
        $this->limiter()->allow('203.0.113.7');
        foreach (array_keys($this->store) as $key) {
            self::assertStringNotContainsString('203.0.113.7', $key);
            self::assertStringNotContainsString('203_0_113_7', $key);
        }
    }
}
