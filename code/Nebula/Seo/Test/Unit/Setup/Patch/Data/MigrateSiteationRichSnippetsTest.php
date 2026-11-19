<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\Setup\Patch\Data;

use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\Setup\Patch\Data\MigrateSiteationRichSnippets;
use PHPUnit\Framework\TestCase;

class MigrateSiteationRichSnippetsTest extends TestCase
{
    public function testOnlyTheSectionChanges(): void
    {
        self::assertSame(
            'nebula_richsnippets/product/offer_mode',
            MigrateSiteationRichSnippets::newPath('siteation_richsnippets/product/offer_mode')
        );
    }

    public function testTheNewSectionIsTheOneTheModuleReads(): void
    {
        self::assertSame(Config::SECTION, MigrateSiteationRichSnippets::NEW_SECTION);
    }
}
