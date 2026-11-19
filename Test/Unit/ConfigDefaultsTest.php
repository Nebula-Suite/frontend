<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use PHPUnit\Framework\TestCase;

class ConfigDefaultsTest extends TestCase
{
    public function testAnswerLifetimeDefaultsTo180AndLogRetentionTo365(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/config.xml');
        self::assertNotFalse($xml);

        self::assertSame('180', (string) $xml->default->nebula_cookie_consent->general->lifetime);
        self::assertSame('365', (string) $xml->default->nebula_cookie_consent->log->retention_days);
    }
}
