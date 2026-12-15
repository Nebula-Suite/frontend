<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use Nebula\CookieConsent\Api\Log\AuditFieldInterface;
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

    private function field(string $column, ?string $key, ?callable $valid = null, ?callable $resolve = null): AuditFieldInterface
    {
        $field = $this->createStub(AuditFieldInterface::class);
        $field->method('getColumn')->willReturn($column);
        $field->method('getBodyKey')->willReturn($key);
        $field->method('isValid')->willReturnCallback($valid ?? static fn (mixed $value): bool => true);
        $field->method('resolve')->willReturnCallback($resolve ?? static fn (mixed $value, int $storeId): mixed => $value);

        return $field;
    }

    private function auditPayload(): Payload
    {
        return new Payload([
            $this->field(
                'source',
                'src',
                static fn (mixed $value): bool => $value === null || in_array($value, ['accept_all', 'custom'], true)
            ),
            $this->field('text_version', null, null, static fn (mixed $value, int $storeId): int => $storeId * 10),
        ]);
    }

    public function testFreeDeclaresNoAuditKeys(): void
    {
        self::assertSame([], (new Payload())->getAuditKeys());
    }

    public function testARegisteredFieldAcceptsItsKeyAndAddsItsColumn(): void
    {
        $payload = $this->auditPayload();
        self::assertSame(['src'], $payload->getAuditKeys());
        self::assertSame(
            [
                'consent_id' => self::UUID,
                'categories' => 'necessary,statistics,marketing',
                'schema_version' => 1,
                'policy_version' => 2,
                'source' => 'accept_all',
                'text_version' => 30,
            ],
            $payload->parse(self::body(['src' => 'accept_all']), 3)
        );
    }

    public function testADeclaredKeyIsOptional(): void
    {
        $entry = $this->auditPayload()->parse(self::body(), 1);
        self::assertNotNull($entry);
        self::assertNull($entry['source']);
        self::assertSame(10, $entry['text_version']);
    }

    public function testAFieldCanRefuseTheBody(): void
    {
        self::assertNull($this->auditPayload()->parse(self::body(['src' => 'forged'])));
    }

    public function testKeysNoFieldDeclaredAreStillRefused(): void
    {
        $payload = $this->auditPayload();
        self::assertNull($payload->parse(self::body(['ip' => '1.2.3.4'])));
        self::assertNull($payload->parse(self::body(['src' => 'custom', 'ts' => 1])));
    }

    /** @return array<string, array{string, ?string}> */
    public static function forbiddenFields(): array
    {
        return [
            'ip column' => ['ip_address', null],
            'agent column' => ['user_agent', 'ua'],
            'core column' => ['consent_id', null],
            'store column' => ['store_id', null],
            'odd column name' => ['Source;DROP', null],
            'core key' => ['source', 'id'],
            'odd key' => ['source', 'S R C'],
        ];
    }

    #[DataProvider('forbiddenFields')]
    public function testAFieldMayNotStorePersonalDataOrOverwriteTheCore(string $column, ?string $key): void
    {
        $this->expectException(\LogicException::class);
        new Payload([$this->field($column, $key)]);
    }

    public function testTwoFieldsMayNotShareAColumnOrKey(): void
    {
        $this->expectException(\LogicException::class);
        new Payload([$this->field('source', 'src'), $this->field('origin', 'src')]);
    }
}
