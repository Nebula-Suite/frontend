<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Nebula\Reviews\Model\Config\Source\RequestStatus;
use Nebula\Reviews\Model\ResourceModel\QueuedRequest\Collection;
use PHPUnit\Framework\TestCase;

/**
 * The grid's aliases resolve only through the registries Nebula Admin reads, which no gate checks without a shop.
 */
class QueueGridBindingTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testCollectionAliasIsBoundOnTheGridCollectionRegistry(): void
    {
        $alias = $this->grid()['dataSource']['config']['collection'];

        self::assertSame(
            Collection::class,
            $this->binding('Nebula\\Grid\\Model\\Registry\\CollectionRegistry', $alias)
        );
    }

    public function testStatusFilterAliasIsBoundOnTheFilterOptionSourceRegistry(): void
    {
        $alias = $this->grid()['columns']['status']['filterOptionsSource'];

        self::assertSame(
            RequestStatus::class,
            $this->binding('Nebula\\Component\\Model\\Registry\\FilterOptionSourceRegistry', $alias)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function grid(): array
    {
        $json = (string) file_get_contents(self::ROOT . '/view/adminhtml/grid/nebula_reviews_request_listing.json');

        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param string $type registry class the binding must sit on
     * @param string $alias item name
     * @return string|null bound class, null when the alias is not on that type
     */
    private function binding(string $type, string $alias): ?string
    {
        $dom = new \DOMDocument();
        $dom->load(self::ROOT . '/etc/di.xml');
        $nodes = (new \DOMXPath($dom))->query(sprintf(
            '/config/type[@name="%s"]/arguments/argument[@name="bindings"]/item[@name="%s"]',
            $type,
            $alias
        ));

        return $nodes !== false && $nodes->length === 1 ? trim((string) $nodes->item(0)?->textContent) : null;
    }
}
