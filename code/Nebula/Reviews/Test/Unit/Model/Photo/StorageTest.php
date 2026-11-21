<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Photo;

use Magento\Framework\Filesystem;
use Nebula\Reviews\Model\Photo\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StorageTest extends TestCase
{
    public function testNewTokenIsAToken(): void
    {
        $storage = new Storage($this->createMock(Filesystem::class));

        $first = $storage->newToken();

        self::assertTrue($storage->isToken($first));
        self::assertNotSame($first, $storage->newToken());
    }

    public function testPathIsShardedByTheFirstTwoCharacters(): void
    {
        $token = str_repeat('ab', 16);

        $path = (new Storage($this->createMock(Filesystem::class)))->path($token, Storage::SIZE_THUMB);

        self::assertSame('nebula_reviews/photos/ab/' . $token . '-thumb.jpg', $path);
    }

    #[DataProvider('notTokens')]
    public function testPathRefusesAnythingButAToken(string $token): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Storage($this->createMock(Filesystem::class)))->path($token, Storage::SIZE_FULL);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notTokens(): array
    {
        return [
            'traversal' => ['../../../../etc/passwd'],
            'upper case' => [str_repeat('AB', 16)],
            'too short' => ['abc'],
            'trailing newline' => [str_repeat('ab', 16) . "\n"],
        ];
    }

    public function testPathRefusesAnUnknownSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new Storage($this->createMock(Filesystem::class)))->path(str_repeat('ab', 16), 'huge');
    }
}
