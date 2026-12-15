<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\Robots;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;

/**
 * The product attributes layered navigation can filter on (is_filterable or is_filterable_in_search),
 * each of which is its own query parameter on a filtered category or search page.
 */
class FilterableAttributes
{
    /** @var array<string, string>|null */
    private ?array $labels = null;

    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * @return list<string> Attribute codes.
     */
    public function codes(): array
    {
        return array_map('strval', array_keys($this->labels()));
    }

    /**
     * @return array<string, string> Attribute code to its admin label, sorted by label.
     */
    public function labels(): array
    {
        if ($this->labels !== null) {
            return $this->labels;
        }

        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from(['ea' => $this->resource->getTableName('eav_attribute')], ['attribute_code', 'frontend_label'])
            ->join(
                ['cea' => $this->resource->getTableName('catalog_eav_attribute')],
                'cea.attribute_id = ea.attribute_id',
                []
            )
            ->join(['et' => $this->resource->getTableName('eav_entity_type')], 'et.entity_type_id = ea.entity_type_id', [])
            ->where('et.entity_type_code = ?', Product::ENTITY)
            ->where('cea.is_filterable > 0 OR cea.is_filterable_in_search > 0');

        $labels = [];
        foreach ($connection->fetchPairs($select) as $code => $label) {
            $labels[(string) $code] = (string) ($label ?: $code);
        }
        asort($labels, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->labels = $labels;
    }
}
