<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Photo;

use Magento\Framework\Exception\LocalizedException;
use Nebula\Reviews\Model\Photo\Processor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProcessorTest extends TestCase
{
    use ImageFixture;

    public function testLargePhotoIsScaledDownToJpeg(): void
    {
        $result = (new Processor())->process($this->image('png', 3200, 1600));

        self::assertSame([1600, 800], [$result['width'], $result['height']]);
        self::assertSame([1600, 800, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring($result['full']), 0, 3));
        self::assertSame([480, 240, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring($result['thumb']), 0, 3));
    }

    public function testSmallPhotoIsNotEnlarged(): void
    {
        $result = (new Processor())->process($this->image('webp', 300, 400));

        self::assertSame([300, 400], [$result['width'], $result['height']]);
        self::assertSame([300, 400], array_slice((array) getimagesizefromstring($result['thumb']), 0, 2));
    }

    public function testOutputCarriesNoExif(): void
    {
        $result = (new Processor())->process($this->image('jpeg', 400, 300));

        self::assertStringNotContainsString('Exif', $result['full']);
        self::assertStringNotContainsString('Exif', $result['thumb']);
    }

    public function testUnreadableFileThrows(): void
    {
        $this->expectException(LocalizedException::class);

        (new Processor())->process($this->file('not an image'));
    }

    /**
     * Source corners are A top left, B top right, C bottom left, D bottom right. Each row lists
     * which source corner the EXIF spec puts at the top left, top right, bottom left and bottom right.
     *
     * @return array<string, array{int, string}>
     */
    public static function orientations(): array
    {
        return [
            '1 normal' => [1, 'ABCD'],
            '2 mirror horizontal' => [2, 'BADC'],
            '3 rotate 180' => [3, 'DCBA'],
            '4 mirror vertical' => [4, 'CDAB'],
            '5 transpose' => [5, 'ACBD'],
            '6 rotate 90 clockwise' => [6, 'CADB'],
            '7 transverse' => [7, 'DBCA'],
            '8 rotate 90 counter clockwise' => [8, 'BDAC'],
        ];
    }

    #[DataProvider('orientations')]
    public function testExifOrientationPutsCornersWhereTheSpecSaysAndSwapsSidesFor5To8(
        int $orientation,
        string $expected
    ): void {
        if (!function_exists('exif_read_data')) {
            self::markTestSkipped('The exif extension is not loaded.');
        }
        $result = (new Processor())->process($this->orientedJpeg($orientation));

        $output = imagecreatefromstring($result['full']);
        $width = imagesx($output);
        $height = imagesy($output);
        self::assertSame($orientation >= 5 ? [40, 80] : [80, 40], [$width, $height]);
        $actual = '';
        foreach ([[2, 2], [$width - 3, 2], [2, $height - 3], [$width - 3, $height - 3]] as [$x, $y]) {
            $actual .= $this->corner($output, $x, $y);
        }
        self::assertSame($expected, $actual);
    }

    /**
     * A 80x40 JPEG with four coloured corner blocks and the given EXIF orientation.
     *
     * @param int $orientation
     * @return string path
     */
    private function orientedJpeg(int $orientation): string
    {
        $image = imagecreatetruecolor(80, 40);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        $blocks = [[0, 0, [255, 0, 0]], [60, 0, [0, 255, 0]], [0, 20, [0, 0, 255]], [60, 20, [255, 255, 0]]];
        foreach ($blocks as [$x, $y, [$r, $g, $b]]) {
            imagefilledrectangle($image, $x, $y, $x + 19, $y + 19, (int) imagecolorallocate($image, $r, $g, $b));
        }
        ob_start();
        imagejpeg($image, null, 100);
        $jpeg = (string) ob_get_clean();
        $tiff = "MM\x00\x2a\x00\x00\x00\x08\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01"
            . pack('n', $orientation) . "\x00\x00\x00\x00\x00\x00";
        $app1 = "Exif\x00\x00" . $tiff;

        return $this->file(substr($jpeg, 0, 2) . "\xff\xe1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2));
    }

    /**
     * @param \GdImage $image
     * @param int $x
     * @param int $y
     * @return string A, B, C or D for the nearest source corner colour
     */
    private function corner(\GdImage $image, int $x, int $y): string
    {
        $rgb = imagecolorat($image, $x, $y);
        $pixel = [($rgb >> 16) & 255, ($rgb >> 8) & 255, $rgb & 255];
        $palette = ['A' => [255, 0, 0], 'B' => [0, 255, 0], 'C' => [0, 0, 255], 'D' => [255, 255, 0]];
        $best = 'A';
        $bestDistance = PHP_INT_MAX;
        foreach ($palette as $letter => $colour) {
            $distance = array_sum(array_map(static fn ($a, $b) => ($a - $b) ** 2, $pixel, $colour));
            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$letter, $distance];
            }
        }

        return $best;
    }
}
