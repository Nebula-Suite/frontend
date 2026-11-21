<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;

/**
 * Review photo files under var/nebula_reviews/photos, which the web server never serves. The only
 * way to a photo is the controller that checks the review is approved. File names are a random
 * token, so nothing about the customer or the upload is in a path.
 */
class Storage
{
    public const SIZE_FULL = 'full';
    public const SIZE_THUMB = 'thumb';
    private const BASE = 'nebula_reviews/photos';

    /**
     * @param Filesystem $filesystem
     */
    public function __construct(
        private readonly Filesystem $filesystem
    ) {
    }

    /**
     * @return string 32 hex characters
     */
    public function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * @param string $token
     * @return bool
     */
    public function isToken(string $token): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $token) === 1;
    }

    /**
     * @param string $token
     * @param string $full JPEG bytes
     * @param string $thumb JPEG bytes
     * @return void
     */
    public function write(string $token, string $full, string $thumb): void
    {
        $this->dir()->writeFile($this->path($token, self::SIZE_FULL), $full);
        $this->dir()->writeFile($this->path($token, self::SIZE_THUMB), $thumb);
    }

    /**
     * @param string $token
     * @param string $size
     * @return string|null JPEG bytes, or null when the file is gone
     */
    public function read(string $token, string $size): ?string
    {
        $path = $this->path($token, $size);

        return $this->dir()->isFile($path) ? $this->dir()->readFile($path) : null;
    }

    /**
     * @param string $token
     * @return void
     */
    public function delete(string $token): void
    {
        foreach ([self::SIZE_FULL, self::SIZE_THUMB] as $size) {
            $path = $this->path($token, $size);
            if ($this->dir()->isFile($path)) {
                $this->dir()->delete($path);
            }
        }
    }

    /**
     * @param string $token
     * @param string $size
     * @return string relative to var/
     */
    public function path(string $token, string $size): string
    {
        if (!$this->isToken($token) || !in_array($size, [self::SIZE_FULL, self::SIZE_THUMB], true)) {
            throw new \InvalidArgumentException('Not a review photo token or size.');
        }

        return self::BASE . '/' . substr($token, 0, 2) . '/' . $token . '-' . $size . '.jpg';
    }

    /**
     * @return WriteInterface
     */
    private function dir(): WriteInterface
    {
        return $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
    }
}
