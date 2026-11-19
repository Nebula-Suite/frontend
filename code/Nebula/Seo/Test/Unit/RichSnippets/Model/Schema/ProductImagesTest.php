<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\Schema\ProductImages;

class ProductImagesTest extends TestCase
{
    private const BASE = 'https://shop.test/media/catalog/product/';

    public function testGalleryImagesComeInGalleryOrderAsAbsoluteUrls(): void
    {
        $urls = ProductImages::urls(self::BASE, [
            ['file' => '/b/a/balk-zij.jpg', 'position' => '3', 'disabled' => '0'],
            ['file' => '/b/a/balk.jpg', 'position' => '1', 'disabled' => '0'],
            ['file' => '/b/a/balk-detail.jpg', 'position' => '2', 'disabled' => '0'],
        ], '/b/a/balk.jpg', 10);

        self::assertSame([
            self::BASE . 'b/a/balk.jpg',
            self::BASE . 'b/a/balk-detail.jpg',
            self::BASE . 'b/a/balk-zij.jpg',
        ], $urls);
    }

    public function testHiddenRemovedVideoAndDuplicateEntriesAreLeftOut(): void
    {
        $urls = ProductImages::urls(self::BASE, [
            ['file' => '/a.jpg', 'position' => 1],
            ['file' => '/hidden.jpg', 'position' => 2, 'disabled' => '1'],
            ['file' => '/removed.jpg', 'position' => 3, 'removed' => '1'],
            ['file' => '/video.jpg', 'position' => 4, 'media_type' => 'external-video'],
            ['file' => '/a.jpg', 'position' => 5],
            ['file' => 'no_selection', 'position' => 6],
            'not a row',
            ['file' => '/b.jpg'],
        ], '/a.jpg', 10);

        self::assertSame([self::BASE . 'a.jpg', self::BASE . 'b.jpg'], $urls);
    }

    public function testWithoutAGalleryTheBaseImageIsUsed(): void
    {
        self::assertSame([self::BASE . 'm/a/main.jpg'], ProductImages::urls(self::BASE, [], '/m/a/main.jpg', 10));
        self::assertSame(
            [self::BASE . 'm/a/main.jpg'],
            ProductImages::urls(self::BASE, [['file' => '/x.jpg', 'disabled' => '1']], '/m/a/main.jpg', 10)
        );
        self::assertSame([], ProductImages::urls(self::BASE, [], 'no_selection', 10));
        self::assertSame([], ProductImages::urls(self::BASE, [], '', 10));
    }

    public function testTheListIsCapped(): void
    {
        $gallery = [];
        for ($i = 1; $i <= 5; $i++) {
            $gallery[] = ['file' => "/img-$i.jpg", 'position' => $i];
        }

        self::assertCount(3, ProductImages::urls(self::BASE, $gallery, '', 3));
        self::assertSame([self::BASE . 'img-1.jpg'], ProductImages::urls(self::BASE, $gallery, '', 0));
    }
}
