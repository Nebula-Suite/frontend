<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

/**
 * Pixel size of an image in the media folder, for the width and height of its `<img>`.
 */
class MediaImageSize
{
    public function __construct(
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * Size of the file a media URL points at; null for an external or unreadable one.
     *
     * @param string $url
     * @return array{width: int, height: int}|null
     */
    public function of(string $url): ?array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $start = strpos($path, '/media/');
        $file = $start === false ? '' : rawurldecode(substr($path, $start + strlen('/media/')));
        if ($file === '' || str_contains($file, '..')) {
            return null;
        }

        try {
            $media = $this->filesystem->getDirectoryRead(DirectoryList::MEDIA);
            if (!$media->isFile($file)) {
                return null;
            }
            if (str_ends_with(strtolower($file), '.svg')) {
                return $this->svg($media->readFile($file));
            }
            $size = getimagesizefromstring($media->readFile($file));
        } catch (\Throwable) {
            return null;
        }

        return $size ? $this->size((float) $size[0], (float) $size[1]) : null;
    }

    /**
     * @param string $source
     * @return array{width: int, height: int}|null
     */
    private function svg(string $source): ?array
    {
        if (!preg_match('/<svg\b[^>]*>/i', $source, $tag)) {
            return null;
        }
        $hasSize = preg_match('/\swidth=["\']([\d.]+)(?:px)?["\']/', $tag[0], $width)
            && preg_match('/\sheight=["\']([\d.]+)(?:px)?["\']/', $tag[0], $height);
        if ($hasSize) {
            return $this->size((float) $width[1], (float) $height[1]);
        }

        return preg_match('/\sviewBox=["\']\s*\S+[\s,]+\S+[\s,]+([\d.]+)[\s,]+([\d.]+)/', $tag[0], $box)
            ? $this->size((float) $box[1], (float) $box[2])
            : null;
    }

    /**
     * @param float $width
     * @param float $height
     * @return array{width: int, height: int}|null
     */
    private function size(float $width, float $height): ?array
    {
        $size = ['width' => (int) round($width), 'height' => (int) round($height)];

        return $size['width'] > 0 && $size['height'] > 0 ? $size : null;
    }
}
