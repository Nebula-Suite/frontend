<?php

declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Canonical\Model\Config;

use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\ElementInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Nebula\Seo\Canonical\Model\Config\CoreCanonicalComment;
use PHPUnit\Framework\TestCase;

class CoreCanonicalCommentTest extends TestCase
{
    public function testWithoutTheProSectionTheNoteHasNoLink(): void
    {
        $text = $this->comment(null, [])->getCommentText('1');

        $this->assertStringContainsString('Managed by Nebula SEO', $text);
        $this->assertStringNotContainsString('<a ', $text);
    }

    public function testWithTheProSectionTheNoteLinksToItKeepingTheScope(): void
    {
        $url = $this->createMock(UrlInterface::class);
        $url->expects($this->once())
            ->method('getUrl')
            ->with('adminhtml/system_config/edit', ['section' => 'nebula_canonical_hreflang', 'store' => '2'])
            ->willReturn('https://shop.test/admin/system_config/edit/section/nebula_canonical_hreflang/store/2/');

        $text = $this->comment('nebula_canonical_hreflang', ['store' => '2'], $url)->getCommentText('1');

        $this->assertStringContainsString(
            '<a href="https://shop.test/admin/system_config/edit/section/nebula_canonical_hreflang/store/2/">',
            $text
        );
    }

    /**
     * @param string|null $sectionId The id of the Pro section, or null when it does not exist.
     * @param array<string, string> $params Request params.
     */
    private function comment(?string $sectionId, array $params, ?UrlInterface $url = null): CoreCanonicalComment
    {
        $element = $this->createStub(ElementInterface::class);
        $element->method('getLabel')->willReturn($sectionId === null ? '' : 'Nebula Canonical & Hreflang');
        $structure = $this->createStub(Structure::class);
        $structure->method('getElement')->willReturn($element);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $key) => $params[$key] ?? null);

        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeUrl')->willReturnArgument(0);

        return new CoreCanonicalComment(
            $structure,
            $url ?? $this->createStub(UrlInterface::class),
            $request,
            $escaper
        );
    }
}
