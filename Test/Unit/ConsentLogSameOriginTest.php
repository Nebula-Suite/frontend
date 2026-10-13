<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Magento\Framework\App\Request\Http;
use Nebula\CookieConsent\Model\Log\SameOrigin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConsentLogSameOriginTest extends TestCase
{
    /** @param array<string, string> $headers */
    private function request(array $headers, string $host = 'shop.test'): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getHeader')->willReturnCallback(static fn (string $name) => $headers[$name] ?? false);
        $request->method('getHttpHost')->willReturnCallback(
            static fn (bool $trimPort = true) => $trimPort ? explode(':', $host)[0] : $host
        );

        return $request;
    }

    /** @return array<string, array{array<string, string>, string, bool}> */
    public static function cases(): array
    {
        $json = ['Content-Type' => 'application/json'];

        return [
            'same origin fetch' => [$json + ['Origin' => 'https://shop.test', 'Sec-Fetch-Site' => 'same-origin'], 'shop.test', true],
            'charset suffix' => [['Content-Type' => 'application/json; charset=utf-8', 'Origin' => 'https://shop.test'], 'shop.test', true],
            'no origin header' => [$json, 'shop.test', true],
            'explicit port' => [$json + ['Origin' => 'https://shop.test:8443'], 'shop.test:8443', true],
            'form post' => [['Content-Type' => 'application/x-www-form-urlencoded', 'Origin' => 'https://shop.test'], 'shop.test', false],
            'text plain' => [['Content-Type' => 'text/plain'], 'shop.test', false],
            'no content type' => [[], 'shop.test', false],
            'other origin' => [$json + ['Origin' => 'https://evil.test'], 'shop.test', false],
            'lookalike origin' => [$json + ['Origin' => 'https://shop.test.evil.test'], 'shop.test', false],
            'other port' => [$json + ['Origin' => 'https://shop.test:9000'], 'shop.test:8443', false],
            'null origin' => [$json + ['Origin' => 'null'], 'shop.test', false],
            'cross site fetch' => [$json + ['Sec-Fetch-Site' => 'cross-site'], 'shop.test', false],
            'same site fetch' => [$json + ['Sec-Fetch-Site' => 'same-site'], 'shop.test', false],
        ];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('cases')]
    public function testGuardsTheEndpoint(array $headers, string $host, bool $expected): void
    {
        self::assertSame($expected, (new SameOrigin())->isSameOrigin($this->request($headers, $host)));
    }
}
