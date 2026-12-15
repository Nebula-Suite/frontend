<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Model;

use Magento\Framework\View\Design\ThemeInterface;
use Nebula\LayoutStrip\Model\StorefrontThemeMatcher;
use PHPUnit\Framework\TestCase;

class StorefrontThemeMatcherTest extends TestCase
{
    public function testMatchesListedThemeDirectly(): void
    {
        $matcher = new StorefrontThemeMatcher(['Nebula/Storefront' => true]);

        self::assertTrue($matcher->matches($this->theme('Nebula/Storefront')));
    }

    public function testMatchesThroughParentChain(): void
    {
        $matcher = new StorefrontThemeMatcher(['Nebula/Storefront' => true]);
        $grandchild = $this->theme('Shop/Custom', $this->theme('Nebula/StorefrontChild', $this->theme('Nebula/Storefront')));

        self::assertTrue($matcher->matches($grandchild));
    }

    public function testDoesNotMatchUnrelatedChain(): void
    {
        $matcher = new StorefrontThemeMatcher(['Nebula/Storefront' => true]);

        self::assertFalse($matcher->matches($this->theme('Magento/luma', $this->theme('Magento/blank'))));
    }

    public function testDisabledEntriesAreIgnored(): void
    {
        $matcher = new StorefrontThemeMatcher(['Nebula/Storefront' => false, 'Shop/Other' => 'false', 'Shop/On' => 'true']);

        self::assertFalse($matcher->matches($this->theme('Nebula/Storefront')));
        self::assertFalse($matcher->matches($this->theme('Shop/Other')));
        self::assertTrue($matcher->matches($this->theme('Shop/On')));
        self::assertSame(['Shop/On' => true], $matcher->getThemeCodes());
    }

    /**
     * @param string $code
     * @param ThemeInterface|null $parent
     * @return ThemeInterface
     */
    private function theme(string $code, ?ThemeInterface $parent = null): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getCode')->willReturn($code);
        $theme->method('getId')->willReturn(crc32($code));
        $theme->method('getParentTheme')->willReturn($parent);

        return $theme;
    }
}
