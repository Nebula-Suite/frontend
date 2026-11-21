<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Photo;

use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;

/**
 * The HTTP answer for a review photo: the JPEG, or an empty 404 that says nothing about whether the
 * photo exists.
 */
class Response
{
    /**
     * @param RawFactory $rawFactory
     * @param Storage $storage
     */
    public function __construct(
        private readonly RawFactory $rawFactory,
        private readonly Storage $storage
    ) {
    }

    /**
     * @param string $token checked as servable by the caller
     * @param string $size Storage::SIZE_FULL or Storage::SIZE_THUMB
     * @param string $cacheControl
     * @return Raw
     */
    public function photo(string $token, string $size, string $cacheControl): Raw
    {
        $bytes = $this->storage->read($token, $size);
        if ($bytes === null) {
            return $this->notFound();
        }
        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'image/jpeg', true)
            ->setHeader('Content-Length', (string) strlen($bytes), true)
            ->setHeader('Cache-Control', $cacheControl, true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true)
            ->setHeader('Content-Disposition', 'inline', true)
            ->setContents($bytes);

        return $result;
    }

    /**
     * @return Raw
     */
    public function notFound(): Raw
    {
        $result = $this->rawFactory->create();
        $result->setHttpResponseCode(404)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setContents('');

        return $result;
    }

    /**
     * @param string $size
     * @return string a known size, the thumbnail for anything else
     */
    public function size(string $size): string
    {
        return $size === Storage::SIZE_FULL ? Storage::SIZE_FULL : Storage::SIZE_THUMB;
    }
}
