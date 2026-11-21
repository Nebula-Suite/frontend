<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Photo;

use Magento\Framework\App\Request\Http;
use Nebula\Reviews\Model\Photo\Config;
use Nebula\Reviews\Model\Photo\Processor;
use Nebula\Reviews\Model\Photo\Storage;
use Nebula\Reviews\Model\Photo\Upload;
use Nebula\Reviews\Model\Photo\Validator;
use Nebula\Reviews\Model\ResourceModel\Photo as PhotoResource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UploadTest extends TestCase
{
    /** @var Http&MockObject */
    private Http $request;

    /** @var Config&MockObject */
    private Config $config;

    /** @var Validator&MockObject */
    private Validator $validator;

    /** @var Processor&MockObject */
    private Processor $processor;

    /** @var Storage&MockObject */
    private Storage $storage;

    /** @var PhotoResource&MockObject */
    private PhotoResource $photos;

    protected function setUp(): void
    {
        $this->request = $this->createMock(Http::class);
        $this->config = $this->createMock(Config::class);
        $this->validator = $this->createMock(Validator::class);
        $this->processor = $this->createMock(Processor::class);
        $this->storage = $this->createMock(Storage::class);
        $this->photos = $this->createMock(PhotoResource::class);
        $this->config->method('isEnabled')->willReturn(true);
        $this->config->method('maxCount')->willReturn(3);
        $this->config->method('maxBytes')->willReturn(5242880);
    }

    public function testPhpMultiFileShapeIsFlattenedAndEmptySlotsDropped(): void
    {
        $this->posted([
            'name' => ['a.jpg', '', 'b.png'],
            'tmp_name' => ['/tmp/a', '', '/tmp/b'],
            'size' => [10, 0, 20],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
        ]);

        self::assertSame([
            ['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => 0],
            ['name' => 'b.png', 'tmp_name' => '/tmp/b', 'size' => 20, 'error' => 0],
        ], $this->upload()->files());
    }

    public function testPerFileShapeIsKept(): void
    {
        $this->posted([
            ['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => UPLOAD_ERR_OK],
        ]);

        self::assertCount(1, $this->upload()->files());
    }

    public function testNoFieldMeansNoFiles(): void
    {
        $this->posted(null);

        self::assertSame([], $this->upload()->files());
    }

    public function testReviewWithoutPhotosPassesTheCheck(): void
    {
        $this->posted(null);
        $this->validator->expects(self::never())->method('validate');

        self::assertSame([], $this->upload()->check(1));
    }

    public function testStoreWritesEachPhotoInOrder(): void
    {
        $this->posted([
            ['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => UPLOAD_ERR_OK],
            ['name' => 'b.jpg', 'tmp_name' => '/tmp/b', 'size' => 10, 'error' => UPLOAD_ERR_OK],
        ]);
        $this->validator->method('validate')->willReturn([]);
        $this->processor->method('process')->willReturn(['full' => 'F', 'thumb' => 'T', 'width' => 800, 'height' => 600]);
        $this->storage->method('newToken')->willReturnOnConsecutiveCalls('t1', 't2');
        $this->storage->expects(self::exactly(2))->method('write');
        $added = [];
        $this->photos->method('add')->willReturnCallback(
            function (int $reviewId, string $token, int $w, int $h, int $position) use (&$added): void {
                $added[] = [$reviewId, $token, $position];
            }
        );

        $upload = $this->upload();

        self::assertSame(2, $upload->store(7, 1));
        self::assertSame([[7, 't1', 0], [7, 't2', 1]], $added);
        self::assertSame(0, $upload->store(7, 1), 'a second save in the same request stores nothing again');
    }

    public function testStoreDoesNothingWhilePhotosAreOff(): void
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->willReturn(false);
        $this->config = $config;
        $this->posted([['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => UPLOAD_ERR_OK]]);
        $this->photos->expects(self::never())->method('add');

        self::assertSame(0, $this->upload()->store(7, 1));
    }

    public function testStoreDoesNothingWhenACheckFails(): void
    {
        $this->posted([['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => UPLOAD_ERR_OK]]);
        $this->validator->method('validate')->willReturn([__('bad')]);
        $this->photos->expects(self::never())->method('add');

        self::assertSame(0, $this->upload()->store(7, 1));
    }

    public function testPhotoThatCannotBeDecodedIsLeftOut(): void
    {
        $this->posted([
            ['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'size' => 10, 'error' => UPLOAD_ERR_OK],
            ['name' => 'b.jpg', 'tmp_name' => '/tmp/b', 'size' => 10, 'error' => UPLOAD_ERR_OK],
        ]);
        $this->validator->method('validate')->willReturn([]);
        $this->processor->method('process')->willReturnCallback(
            static fn (string $path): array => $path === '/tmp/a'
                ? throw new \RuntimeException('corrupt')
                : ['full' => 'F', 'thumb' => 'T', 'width' => 800, 'height' => 600]
        );
        $this->storage->method('newToken')->willReturn('t');
        $this->photos->expects(self::once())->method('add')->with(7, 't', 800, 600, 0);

        self::assertSame(1, $this->upload()->store(7, 1));
    }

    /**
     * @param mixed $files
     * @return void
     */
    private function posted(mixed $files): void
    {
        $this->request->method('getFiles')->with(Upload::FIELD)->willReturn($files);
    }

    /**
     * @return Upload
     */
    private function upload(): Upload
    {
        return new Upload(
            $this->request,
            $this->config,
            $this->validator,
            $this->processor,
            $this->storage,
            $this->photos,
            $this->createMock(LoggerInterface::class)
        );
    }
}
