<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Controller\Photo;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Reviews\Controller\Photo\View;
use Nebula\Reviews\Model\Photo\Response;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use PHPUnit\Framework\TestCase;

class ViewTest extends TestCase
{
    private const TOKEN = 'abababababababababababababababab';

    public function testPhotoOfAnApprovedReviewIsServed(): void
    {
        $served = $this->createMock(Raw::class);
        $response = $this->createMock(Response::class);
        $response->method('size')->willReturn(Storage::SIZE_FULL);
        $response->expects(self::once())->method('photo')
            ->with(self::TOKEN, Storage::SIZE_FULL, 'private, max-age=3600')
            ->willReturn($served);

        self::assertSame($served, $this->view(self::TOKEN, true, $response)->execute());
    }

    public function testPhotoTheStorefrontMayNotShowIs404(): void
    {
        $notFound = $this->createMock(Raw::class);
        $response = $this->createMock(Response::class);
        $response->expects(self::never())->method('photo');
        $response->method('notFound')->willReturn($notFound);

        self::assertSame($notFound, $this->view(self::TOKEN, false, $response)->execute());
    }

    public function testMalformedTokenNeverReachesTheDatabase(): void
    {
        $photos = $this->createMock(PhotoResource::class);
        $photos->expects(self::never())->method('isVisible');
        $response = $this->createMock(Response::class);
        $response->method('notFound')->willReturn($this->createMock(Raw::class));

        $this->view('../etc/env.php', true, $response, $photos)->execute();
    }

    /**
     * @param string $token
     * @param bool $visible
     * @param Response $response
     * @param PhotoResource|null $photos
     * @return View
     */
    private function view(string $token, bool $visible, Response $response, ?PhotoResource $photos = null): View
    {
        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['photo', '', $token], ['size', '', 'full']]);
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        if ($photos === null) {
            $photos = $this->createMock(PhotoResource::class);
            $photos->method('isVisible')->with($token, 1)->willReturn($visible);
        }

        return new View($request, $storeManager, $photos, new Storage($this->createMock(\Magento\Framework\Filesystem::class)), $response);
    }
}
