<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model\Schema;

use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\Schema\FaqPageBuilder;

class FaqPageBuilderTest extends TestCase
{
    public function testQuestionsFromEveryVisibleFaqOnThePageMakeOneFaqPage(): void
    {
        $node = FaqPageBuilder::fromContent(self::envelope([
            self::faq([
                self::item(
                    'Leveren jullie <b>op zaterdag</b>?',
                    '<p>Ja, <a href="/levering">tot 12:00</a>.</p><script>x</script>'
                ),
                self::item('', 'An answer without a question'),
                self::item('A question without an answer', '<p> </p>'),
            ]),
            ['uid' => 'r', 'type' => 'row', 'data' => [], 'children' => [
                self::faq([self::item('Nested &amp; found?', 'Yes')]),
            ]],
            self::faq([self::item('Hidden list', 'No')], false),
            self::faq([self::item('Hidden question', 'No', false), self::item('Shown', 'Yes')]),
        ]));

        self::assertSame('FAQPage', $node['@type']);
        self::assertSame(
            ['Leveren jullie op zaterdag?', 'Nested & found?', 'Shown'],
            array_column($node['mainEntity'], 'name')
        );
        self::assertSame(
            ['@type' => 'Answer', 'text' => '<p>Ja, <a href="/levering">tot 12:00</a>.</p>x'],
            $node['mainEntity'][0]['acceptedAnswer']
        );
    }

    public function testAPageWithoutAnFaqGetsNothing(): void
    {
        // A disclosure list is not an FAQ, and an item outside an FAQ list does not count.
        self::assertNull(FaqPageBuilder::fromContent(self::envelope([
            ['uid' => 'd', 'type' => 'disclosure-list', 'data' => [], 'children' => [
                ['uid' => 'd1', 'type' => 'disclosure', 'data' => ['summary' => 'Q', 'body' => 'A'], 'children' => []],
            ]],
            self::item('Stray', 'Item'),
        ])));
        self::assertNull(FaqPageBuilder::fromContent(self::envelope([self::faq([])])));
        self::assertNull(FaqPageBuilder::fromContent('<p>Legacy HTML page</p>'));
        self::assertNull(FaqPageBuilder::fromContent(''));
    }

    /**
     * @param list<array<string, mixed>> $tree
     */
    private static function envelope(array $tree): string
    {
        return (string) json_encode(['_nebula' => 'content', 'schema' => 1, 'tree' => $tree]);
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private static function faq(array $items, bool $visible = true): array
    {
        return [
            'uid' => uniqid(),
            'type' => FaqPageBuilder::LIST_TYPE,
            'is_visible' => $visible,
            'data' => [],
            'children' => $items,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function item(string $question, string $answer, bool $visible = true): array
    {
        return [
            'uid' => uniqid(),
            'type' => FaqPageBuilder::ITEM_TYPE,
            'is_visible' => $visible,
            'data' => ['question' => $question, 'answer' => $answer],
            'children' => [],
        ];
    }
}
