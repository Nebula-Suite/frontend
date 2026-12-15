<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Test\Unit;

use PHPUnit\Framework\TestCase;

class CookieListComponentTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** @return array<string, mixed> */
    private function definition(): array
    {
        $json = file_get_contents(self::ROOT . '/view/adminhtml/component/cookie_list.json');

        return json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testNameMatchesFileAndTemplateExists(): void
    {
        $definition = $this->definition();

        self::assertSame('cookie-list', $definition['name']);
        self::assertSame('Nebula_CookieConsent::component/cookie-list.phtml', $definition['template']);
        self::assertFileExists(self::ROOT . '/view/frontend/templates/component/cookie-list.phtml');
    }

    public function testHeadingIsTranslatableAndTagLimitedToHeadings(): void
    {
        $fields = $this->definition()['fields']['content'];

        self::assertTrue($fields['heading']['translate']);
        self::assertSame(['h2', 'h3', 'h4'], array_column($fields['heading_tag']['options'], 'value'));
    }

    /** Mirrors the category enum of the Nebula Admin component schema, which nebula:lint enforces. */
    public function testCategoryIsAPaletteCategory(): void
    {
        self::assertContains(
            $this->definition()['category'],
            ['structure', 'copy', 'media', 'catalog', 'store']
        );
    }

    public function testComponentIsALeaf(): void
    {
        $definition = $this->definition();

        self::assertFalse($definition['isContainer']);
        self::assertSame('deny', $definition['children']['defaultPolicy']);
    }
}
