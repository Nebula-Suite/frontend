<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Config\Model\Config\Structure\Data;
use Nebula\StorefrontCore\Model\Token\TokenList;
use Nebula\StorefrontCore\Plugin\Config\TokenFields;
use PHPUnit\Framework\TestCase;

class TokenFieldsTest extends TestCase
{
    public function testTokensUnderTheTokensPathBecomeFields(): void
    {
        [$config] = $this->plugin()->beforeMerge($this->createStub(Data::class), [
            'config' => ['system' => ['sections' => ['nebula_storefront' => ['children' => []]]]],
        ]);

        $group = $config['config']['system']['sections']['nebula_storefront']['children']['tokens'];
        self::assertSame('nebula_storefront', $group['path']);
        self::assertArrayHasKey('radius_control', $group['children']);
        self::assertSame('nebula_storefront/tokens', $group['children']['radius_control']['path']);
        self::assertSame('Control Corner Radius', $group['children']['radius_control']['label']);
        self::assertArrayNotHasKey('primary_color', $group['children'], 'Appearance keeps its own fields.');
    }

    public function testAnotherStructureIsLeftAlone(): void
    {
        $config = ['sections' => ['catalog' => ['children' => []]]];

        self::assertSame([$config], $this->plugin()->beforeMerge($this->createStub(Data::class), $config));
    }

    public function testAnUnwrappedStructureIsHandledToo(): void
    {
        [$config] = $this->plugin()->beforeMerge(
            $this->createStub(Data::class),
            ['sections' => ['nebula_storefront' => ['children' => []]]]
        );

        self::assertArrayHasKey('tokens', $config['sections']['nebula_storefront']['children']);
    }

    public function testTheGroupTakesItsPlaceByItsSortOrder(): void
    {
        $children = ['skin' => ['sortOrder' => '10'], 'performance' => ['sortOrder' => '400']];

        [$config] = $this->plugin()->beforeMerge(
            $this->createStub(Data::class),
            ['sections' => ['nebula_storefront' => ['children' => $children]]]
        );

        self::assertSame(['skin', 'tokens', 'performance'], array_keys($config['sections']['nebula_storefront']['children']));
    }

    public function testAMerchantSortOrderForTheGroupIsKept(): void
    {
        $children = ['skin' => ['sortOrder' => '10'], 'tokens' => ['sortOrder' => '500'], 'performance' => ['sortOrder' => '400']];

        [$config] = $this->plugin()->beforeMerge(
            $this->createStub(Data::class),
            ['sections' => ['nebula_storefront' => ['children' => $children]]]
        );

        $groups = $config['sections']['nebula_storefront']['children'];
        self::assertSame(['skin', 'performance', 'tokens'], array_keys($groups));
        self::assertSame('500', $groups['tokens']['sortOrder']);
    }

    private function plugin(): TokenFields
    {
        return new TokenFields(new TokenList());
    }
}
