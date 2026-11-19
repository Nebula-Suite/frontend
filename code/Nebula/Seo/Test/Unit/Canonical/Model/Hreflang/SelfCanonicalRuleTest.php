<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Model\Hreflang;

use Nebula\Seo\Canonical\Model\Hreflang\SelfCanonicalRule;
use Nebula\Seo\SitemapRobots\Model\Robots\Provider\FilterProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SelfCanonicalRuleTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function requests(): array
    {
        return [
            'no query' => [[], true],
            'first page' => [['p' => '1'], true],
            'second page' => [['p' => '2'], false],
            'filtered' => [['color' => '49'], false],
            'category filter' => [['cat' => '12'], false],
            'sorted' => [['product_list_order' => 'name'], false],
            'sort direction' => [['product_list_dir' => 'desc'], false],
            'page size' => [['product_list_limit' => '24'], false],
            'list mode' => [['product_list_mode' => 'list'], false],
            'empty sort' => [['product_list_order' => ''], true],
            'empty filter' => [['color' => ''], true],
            'unwatched param' => [['utm_source' => 'mail'], true],
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('requests')]
    public function testIsSelfCanonical(array $params, bool $expected): void
    {
        $filter = $this->createMock(FilterProvider::class);
        $filter->method('watched')->willReturn(['cat', 'color']);

        self::assertSame($expected, (new SelfCanonicalRule($filter))->isSelfCanonical($params, 1));
    }
}
