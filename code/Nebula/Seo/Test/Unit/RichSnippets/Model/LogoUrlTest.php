<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Seo\RichSnippets\Model\LogoUrl;

class LogoUrlTest extends TestCase
{
    #[DataProvider('values')]
    public function testTheLogoFolderIsAddedOnlyWhenTheConfigValueLacksIt(string $value, string $expected): void
    {
        self::assertSame($expected, LogoUrl::fromConfigValue('https://shop.test/media/', $value));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function values(): array
    {
        return [
            'magento default' => ['default/degouw-logo.png', 'https://shop.test/media/logo/default/degouw-logo.png'],
            'store view folder' => ['stores/2/logo.svg', 'https://shop.test/media/logo/stores/2/logo.svg'],
            'leading slash' => ['/default/logo.png', 'https://shop.test/media/logo/default/logo.png'],
            'folder already there' => ['logo/default/logo.png', 'https://shop.test/media/logo/default/logo.png'],
        ];
    }
}
