<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\HtmlSitemap;

/**
 * Nests flat category rows under their parents. Pure, so the order and the orphan rule are unit
 * tested without a database.
 */
class CategoryTree
{
    /**
     * @param list<array{id: int, parent_id: int, name: string, url: string}> $rows in display order
     * @return list<array{id: int, name: string, url: string, children: list<mixed>}> the children of
     *     $rootId; a row whose parent is not in $rows (inactive, hidden or too deep) is left out with
     *     its whole branch
     */
    public function build(array $rows, int $rootId): array
    {
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[$row['parent_id']][] = $row;
        }

        return $this->childrenOf($rootId, $byParent);
    }

    /**
     * @param array<int, list<array{id: int, parent_id: int, name: string, url: string}>> $byParent
     * @return list<array{id: int, name: string, url: string, children: list<mixed>}>
     */
    private function childrenOf(int $parentId, array $byParent): array
    {
        $nodes = [];
        foreach ($byParent[$parentId] ?? [] as $row) {
            $nodes[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'url' => $row['url'],
                'children' => $this->childrenOf($row['id'], $byParent),
            ];
        }

        return $nodes;
    }
}
