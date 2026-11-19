<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\Schema\CollectionPageBuilder;

class CollectionPageBuilderTest extends TestCase
{
    public function testItemListHoldsTheUrlsInOrderWithPositionsFromTheOffset(): void
    {
        $page = CollectionPageBuilder::fromUrls(
            ['https://shop.test/a.html', ' ', 'https://shop.test/b.html'],
            24,
            'Hout &amp; <b>plaat</b>',
            'https://shop.test/hout.html'
        );

        self::assertSame('CollectionPage', $page['@type']);
        self::assertSame('Hout & plaat', $page['name']);
        self::assertSame('https://shop.test/hout.html', $page['url']);
        $list = $page['mainEntity'];
        self::assertSame('ItemList', $list['@type']);
        self::assertSame(2, $list['numberOfItems']);
        self::assertSame([25, 26], array_column($list['itemListElement'], 'position'));
        self::assertSame(
            ['https://shop.test/a.html', 'https://shop.test/b.html'],
            array_column($list['itemListElement'], 'url')
        );
    }

    public function testListItemsCarryNoPriceOrName(): void
    {
        $page = CollectionPageBuilder::fromUrls(['https://shop.test/a.html'], 0, '', '');

        self::assertSame(['@type', 'position', 'url'], array_keys($page['mainEntity']['itemListElement'][0]));
        self::assertArrayNotHasKey('name', $page);
        self::assertArrayNotHasKey('url', $page);
    }

    public function testNoProductsIsNoList(): void
    {
        self::assertNull(CollectionPageBuilder::fromUrls([], 0, 'Hout', 'https://shop.test/hout.html'));
        self::assertNull(CollectionPageBuilder::fromUrls([''], 0, 'Hout', 'https://shop.test/hout.html'));
    }
}
