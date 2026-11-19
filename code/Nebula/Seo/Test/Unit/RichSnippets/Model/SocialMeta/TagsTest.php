<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\SocialMeta;

use Nebula\Seo\RichSnippets\Model\SocialMeta\Tags;
use PHPUnit\Framework\TestCase;

class TagsTest extends TestCase
{
    public function testAPageWithoutTagsGetsOpenGraphAndALargeImageCard(): void
    {
        $tags = Tags::missing(
            ['title' => 'Duraply', 'description' => 'Plaatmateriaal'],
            [
                'og:type' => 'website',
                'og:title' => 'Duraply',
                'og:description' => 'Plaatmateriaal',
                'og:image' => 'https://example.test/media/duraply.jpg',
                'og:url' => 'https://example.test/duraply',
                'og:site_name' => 'Garnica',
                'og:locale' => 'nl_NL',
            ],
            '@garnica'
        );

        self::assertSame([
            'og:type' => 'website',
            'og:title' => 'Duraply',
            'og:description' => 'Plaatmateriaal',
            'og:image' => 'https://example.test/media/duraply.jpg',
            'og:url' => 'https://example.test/duraply',
            'og:site_name' => 'Garnica',
            'og:locale' => 'nl_NL',
            'twitter:card' => 'summary_large_image',
            'twitter:title' => 'Duraply',
            'twitter:description' => 'Plaatmateriaal',
            'twitter:image' => 'https://example.test/media/duraply.jpg',
            'twitter:site' => '@garnica',
        ], $tags);
    }

    public function testTagsAnotherModuleSetAreKeptAndMirrored(): void
    {
        $existing = [
            'og:type' => 'product',
            'og:title' => 'Aluplex &amp; 40 mm',
            'og:image' => 'https://example.test/aluplex.jpg',
        ];

        $tags = Tags::missing($existing, [
            'og:type' => 'website',
            'og:title' => 'Other',
            'og:url' => 'https://example.test/aluplex',
        ]);

        self::assertSame([
            'og:url' => 'https://example.test/aluplex',
            'twitter:card' => 'summary_large_image',
            'twitter:title' => 'Aluplex &amp; 40 mm',
            'twitter:image' => 'https://example.test/aluplex.jpg',
        ], $tags);
    }

    public function testNoImageGivesASummaryCardAndEmptyValuesPrintNothing(): void
    {
        $tags = Tags::missing(['twitter:site' => '@shop'], ['og:title' => 'Levering', 'og:image' => ' ', 'og:description' => ''], '@other');

        self::assertSame(['og:title' => 'Levering', 'twitter:card' => 'summary', 'twitter:title' => 'Levering'], $tags);
    }

    public function testACompletePageGetsNothing(): void
    {
        $page = [
            'og:title' => 'A',
            'twitter:card' => 'summary',
            'twitter:title' => 'A',
        ];

        self::assertSame([], Tags::missing($page, ['og:title' => 'B']));
    }

    public function testProductPriceTagsAreAddedOnlyWhenMissing(): void
    {
        $defaults = ['og:type' => 'product', 'product:price:amount' => '12.50', 'product:price:currency' => 'EUR'];

        self::assertSame(
            ['og:type' => 'product', 'product:price:amount' => '12.50', 'product:price:currency' => 'EUR', 'twitter:card' => 'summary'],
            Tags::missing([], $defaults)
        );
        self::assertSame(
            ['og:type' => 'product', 'product:price:currency' => 'EUR', 'twitter:card' => 'summary'],
            Tags::missing(['product:price:amount' => '9.99'], $defaults)
        );
    }

    public function testPriceTagsPrintAsPropertyAndNothingElseChanges(): void
    {
        $head = '<meta name="product:price:amount" content="12.50"/>' . "\n"
            . '<meta name="product:price:currency" content="EUR"/>' . "\n"
            . '<meta property="og:type" content="product"/>' . "\n"
            . '<meta name="twitter:card" content="summary"/>';

        self::assertSame(
            '<meta property="product:price:amount" content="12.50"/>' . "\n"
            . '<meta property="product:price:currency" content="EUR"/>' . "\n"
            . '<meta property="og:type" content="product"/>' . "\n"
            . '<meta name="twitter:card" content="summary"/>',
            Tags::priceTagsAsProperty($head)
        );
    }

    public function testPlainStripsTagsAndCutsOnAWord(): void
    {
        self::assertSame('Wit HPL &amp; populier', Tags::plain("<p>Wit&nbsp;HPL &amp;</p><p>populier</p>"));
        self::assertSame('een twee…', Tags::plain('een twee drie', 10));
    }

    public function testTwitterHandleFromSocialLinks(): void
    {
        self::assertSame('@degouw', Tags::twitterHandle(['https://www.facebook.com/degouw', 'https://x.com/degouw/']));
        self::assertSame('@garnica', Tags::twitterHandle(['https://twitter.com/@garnica']));
        self::assertSame('', Tags::twitterHandle(['https://x.com/degouw/status/1', 'https://linkedin.com/company/x']));
    }

    public function testCreatorPrintsOnlyWhenSetAndMissing(): void
    {
        self::assertArrayNotHasKey('twitter:creator', Tags::missing([], ['og:title' => 'A'], '@shop'));
        self::assertSame('@editor', Tags::missing([], ['og:title' => 'A'], '', '@editor')['twitter:creator']);
        self::assertArrayNotHasKey(
            'twitter:creator',
            Tags::missing(['twitter:creator' => '@other'], ['og:title' => 'A'], '', '@editor')
        );
    }

    public function testFirstTakesTheFirstCandidateWithText(): void
    {
        self::assertSame('Meta', Tags::first(120, 'Meta', 'Name'));
        self::assertSame('Name', Tags::first(120, null, ' ', '<p></p>', 'Name'));
        self::assertSame('', Tags::first(120, null, ''));
        self::assertSame('een…', Tags::first(5, 'een twee'));
    }

    public function testHandleNormalisesNameAtNameAndUrl(): void
    {
        self::assertSame('@shop', Tags::handle('shop'));
        self::assertSame('@shop', Tags::handle(' @shop '));
        self::assertSame('@shop', Tags::handle('https://twitter.com/shop'));
        self::assertSame('', Tags::handle(''));
        self::assertSame('', Tags::handle('@sh op'));
    }
}
