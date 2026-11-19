<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model\HtmlSitemap;

use Nebula\Seo\SitemapRobots\Model\HtmlSitemap\CategoryTree;
use PHPUnit\Framework\TestCase;

class CategoryTreeTest extends TestCase
{
    private function row(int $id, int $parentId): array
    {
        return ['id' => $id, 'parent_id' => $parentId, 'name' => 'Cat ' . $id, 'url' => '/c' . $id];
    }

    public function testNestsChildrenInRowOrder(): void
    {
        $tree = (new CategoryTree())->build(
            [$this->row(10, 2), $this->row(11, 2), $this->row(21, 11), $this->row(20, 11), $this->row(30, 21)],
            2
        );

        $this->assertSame([10, 11], array_column($tree, 'id'));
        $this->assertSame([], $tree[0]['children']);
        $this->assertSame([21, 20], array_column($tree[1]['children'], 'id'));
        $this->assertSame([30], array_column($tree[1]['children'][0]['children'], 'id'));
        $this->assertSame(['id' => 30, 'name' => 'Cat 30', 'url' => '/c30', 'children' => []], $tree[1]['children'][0]['children'][0]);
    }

    public function testDropsTheBranchOfAMissingParent(): void
    {
        // 40 is inactive or hidden from the menu, so it is not in the rows: 41 below it must not surface.
        $tree = (new CategoryTree())->build([$this->row(10, 2), $this->row(41, 40)], 2);

        $this->assertSame([10], array_column($tree, 'id'));
    }

    public function testIgnoresRowsOutsideTheRoot(): void
    {
        $this->assertSame([], (new CategoryTree())->build([$this->row(10, 3)], 2));
    }
}
