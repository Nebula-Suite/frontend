<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\SitemapRobots\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Seo\SitemapRobots\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    private function config(?string $filterParams): Config
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($filterParams);

        return new Config($scopeConfig);
    }

    public function testFilterParamsSplitOnCommasAndNewLines(): void
    {
        self::assertSame(
            ['price', 'cat', 'product_list_order', 'color'],
            $this->config("price, cat\nproduct_list_order,,color\n")->getFilterParams(1)
        );
    }

    public function testFilterParamsDropDuplicatesAndAnythingThatWouldWidenTheRule(): void
    {
        self::assertSame(['price', 'cat'], $this->config('price, *, /, a=b, price, cat')->getFilterParams(1));
    }

    public function testEmptyFilterParamsAreNone(): void
    {
        self::assertSame([], $this->config(null)->getFilterParams(1));
    }

    public function testLlmsTxtPagesDropThePageIdSuffixAndDuplicates(): void
    {
        self::assertSame(
            ['shipping', 'returns', 'about-us'],
            $this->config('shipping, returns|12,,about-us,returns')->getLlmsTxtPages(1)
        );
    }

    public function testNoLlmsTxtPagesChosen(): void
    {
        self::assertSame([], $this->config(null)->getLlmsTxtPages(1));
    }
}
