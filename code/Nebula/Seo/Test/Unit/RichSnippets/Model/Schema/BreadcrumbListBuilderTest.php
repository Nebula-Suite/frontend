<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\Schema\BreadcrumbListBuilder;

class BreadcrumbListBuilderTest extends TestCase
{
    public function testPositionsAreSequentialAndTheLastCrumbGetsThePageUrl(): void
    {
        $list = BreadcrumbListBuilder::fromCrumbs([
            'home' => ['label' => 'Home', 'title' => 'Go to Home Page', 'link' => 'https://shop.test/'],
            'category4' => ['label' => 'Hout &amp; plaat', 'link' => 'https://shop.test/hout.html'],
            'empty' => ['label' => '', 'link' => 'https://shop.test/ignored.html'],
            'product' => ['label' => '<b>Balk</b>', 'link' => null],
        ], 'https://shop.test/balk.html');

        self::assertSame('BreadcrumbList', $list['@type']);
        self::assertSame([1, 2, 3], array_column($list['itemListElement'], 'position'));
        self::assertSame(['Home', 'Hout & plaat', 'Balk'], array_column($list['itemListElement'], 'name'));
        self::assertSame('https://shop.test/balk.html', $list['itemListElement'][2]['item']);
    }

    public function testASingleCrumbIsNoTrail(): void
    {
        self::assertNull(BreadcrumbListBuilder::fromCrumbs([['label' => 'Home', 'link' => '/']], '/'));
        self::assertNull(BreadcrumbListBuilder::fromCrumbs([], '/'));
    }
}
