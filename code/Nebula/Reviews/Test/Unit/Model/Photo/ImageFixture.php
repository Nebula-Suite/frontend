<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Photo;

use PHPUnit\Framework\Attributes\After;

/**
 * Real image files made with GD, in a temporary directory removed afterwards.
 */
trait ImageFixture
{
    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * @param string $type jpeg, png or webp
     * @param int $width
     * @param int $height
     * @return string path of the new file
     */
    private function image(string $type, int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
        $path = $this->tempFile();
        match ($type) {
            'jpeg' => imagejpeg($image, $path),
            'png' => imagepng($image, $path),
            'webp' => imagewebp($image, $path),
        };

        return $path;
    }

    /**
     * @param string $contents
     * @return string
     */
    private function file(string $contents): string
    {
        $path = $this->tempFile();
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * @return string
     */
    private function tempFile(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'nrp');
        $this->tempFiles[] = $path;

        return $path;
    }

    /**
     * @return void
     */
    #[After]
    protected function removeTempFiles(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        $this->tempFiles = [];
    }
}
