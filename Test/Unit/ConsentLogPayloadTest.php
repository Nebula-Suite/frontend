<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Model\Log\Payload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConsentLogPayloadTest extends TestCase
{
    private const UUID = '3f2b8c1e-9a4d-4e6f-8b7a-1c2d3e4f5a6b';

    /** @param array<string, mixed> $overrides */
    private static function body(array $overrides = []): string
    {
        return (string) json_encode($overrides + [
            'id' => self::UUID,
            'v' => 1,
            'pv' => 2,
            'c' => ['preferences' => false, 'statistics' => true, 'marketing' => true],
        ]);
    }

    public function testParsesAWellFormedBody(): void
    {
        self::assertSame(
            [
                'consent_id' => self::UUID,
                'categories' => 'necessary,statistics,marketing',
                'schema_version' => 1,
                'policy_version' => 2,
            ],
            (new Payload())->parse(self::body())
        );
    }

    public function testRejectAllLogsNecessaryOnly(): void
    {
        $entry = (new Payload())->parse(self::body([
            'id' => str_repeat('ab', 16),
            'c' => ['preferences' => false, 'statistics' => false, 'marketing' => false],
        ]));
        self::assertSame('necessary', $entry['categories'] ?? null);
    }

    /** @return array<string, array{string}> */
    public static function malformed(): array
    {
        return [
            'empty' => [''],
            'not json' => ['{id:'],
            'list' => ['[1,2]'],
            'too big' => [str_repeat(' ', Payload::MAX_BYTES) . self::body()],
            'extra key' => [self::body(['ts' => 1])],
            'ip smuggled' => [self::body(['ip' => '1.2.3.4'])],
            'missing c' => [(string) json_encode(['id' => self::UUID, 'v' => 1, 'pv' => 1])],
            'bad id' => [self::body(['id' => 'not-an-id'])],
            'upper id' => [self::body(['id' => strtoupper(self::UUID)])],
            'id not string' => [self::body(['id' => 42])],
            'zero policy' => [self::body(['pv' => 0])],
            'string version' => [self::body(['v' => '1'])],
            'float version' => [self::body(['pv' => 1.5])],
            'truthy category' => [self::body(['c' => ['preferences' => 1, 'statistics' => true, 'marketing' => true]])],
            'missing category' => [self::body(['c' => ['preferences' => true, 'statistics' => true]])],
            'unknown category' => [self::body(['c' => ['preferences' => true, 'statistics' => true, 'other' => true]])],
            'too deep' => [self::body(['c' => ['preferences' => [[true]], 'statistics' => true, 'marketing' => true]])],
        ];
    }

    #[DataProvider('malformed')]
    public function testRejectsMalformedBodies(string $body): void
    {
        self::assertNull((new Payload())->parse($body));
    }
}
