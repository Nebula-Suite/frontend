<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Nebula\StorefrontCore\Model\MediaImageSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaImageSizeTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAC0lEQVR4nGNgQAcAABIAAeRVjecAAAAASUVORK5CYII=';

    /**
     * @param array{width: int, height: int}|null $expected
     */
    #[DataProvider('fileProvider')]
    public function testSizeOfAMediaUrl(string $url, string $content, ?array $expected): void
    {
        $this->assertSame($expected, $this->sizeOf($url, $content));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array{width: int, height: int}|null}>
     */
    public static function fileProvider(): array
    {
        $media = 'https://shop.test/media/';
        $png = (string) base64_decode(self::PNG);
        $two = ['width' => 2, 'height' => 1];

        return [
            'a raster file' => [$media . 'label/a.png', $png, $two],
            'with a query string' => [$media . 'label/a.png?v=1', $png, $two],
            'not an image' => [$media . 'label/a.png', 'text', null],
            'SVG attributes' => [$media . 'a.svg', '<svg width="40px" height="20">', ['width' => 40, 'height' => 20]],
            'SVG viewBox' => [$media . 'a.svg', '<svg viewBox="0 0 120.4 32">', ['width' => 120, 'height' => 32]],
            'SVG without a size' => [$media . 'a.svg', '<svg width="100%">', null],
            'outside media' => ['https://example.com/a.png', $png, null],
            'a path that climbs out' => [$media . '../app/a.png', $png, null],
        ];
    }

    private function sizeOf(string $url, string $content): mixed
    {
        $directory = $this->createStub(ReadInterface::class);
        $directory->method('isFile')->willReturn(true);
        $directory->method('readFile')->willReturn($content);
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directory);

        return (new MediaImageSize($filesystem))->of($url);
    }
}
