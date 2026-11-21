<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use GdImage;
use Magento\Framework\Exception\LocalizedException;

/**
 * Decodes a checked upload and writes it again as two JPEGs, a large one for the viewer and a
 * thumbnail for the list. Re-encoding drops everything but the pixels, so camera metadata such as
 * the GPS position never reaches the shop's disk. EXIF orientation is applied first.
 */
class Processor
{
    public const FULL_SIDE = 1600;
    public const THUMB_SIDE = 480;
    private const QUALITY = 82;

    /**
     * @param string $path a file the Validator accepted
     * @return array{full: string, thumb: string, width: int, height: int} JPEG bytes and the large size
     * @throws LocalizedException when GD cannot read the file
     */
    public function process(string $path): array
    {
        $image = $this->orient($this->open($path), $path);
        $full = $this->fit($image, self::FULL_SIDE);
        $thumb = $this->fit($image, self::THUMB_SIDE);
        return [
            'full' => $this->jpeg($full),
            'thumb' => $this->jpeg($thumb),
            'width' => imagesx($full),
            'height' => imagesy($full),
        ];
    }

    /**
     * @param string $path
     * @return GdImage
     * @throws LocalizedException
     */
    private function open(string $path): GdImage
    {
        $type = @getimagesize($path)[2] ?? null;
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image instanceof GdImage) {
            throw new LocalizedException(__('The photo could not be read.'));
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        return $image;
    }

    /**
     * @param GdImage $image
     * @param string $path
     * @return GdImage
     */
    private function orient(GdImage $image, string $path): GdImage
    {
        if (!function_exists('exif_read_data') || (@getimagesize($path)[2] ?? null) !== IMAGETYPE_JPEG) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            6, 7 => 270,
            5, 8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /**
     * Scales down to fit a square of $side, on white so a transparent PNG does not turn black.
     *
     * @param GdImage $image
     * @param int $side
     * @return GdImage
     */
    private function fit(GdImage $image, int $side): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $side / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    /**
     * @param GdImage $image
     * @return string
     */
    private function jpeg(GdImage $image): string
    {
        imageinterlace($image, true);
        ob_start();
        imagejpeg($image, null, self::QUALITY);

        return (string) ob_get_clean();
    }
}
