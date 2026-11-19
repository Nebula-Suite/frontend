<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\ViewModel;

use Magento\Framework\DataObject\IdentityInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Schema\SchemaBuilderInterface;
use Nebula\Seo\RichSnippets\ViewModel\JsonLd;
use PHPUnit\Framework\TestCase;

/**
 * The view model's identities, which Block\JsonLd hands to the full page cache.
 */
class JsonLdIdentitiesTest extends TestCase
{
    public function testIdentitiesComeFromTheListedBuildersThatHaveThem(): void
    {
        $tagged = $this->createStubForIntersectionOfInterfaces([SchemaBuilderInterface::class, IdentityInterface::class]);
        $tagged->method('getIdentities')->willReturn(['nebula_rs_loc']);
        $plain = $this->createStub(SchemaBuilderInterface::class);

        $jsonLd = new JsonLd($this->createStub(Config::class), ['organization' => $tagged, 'website' => $plain]);

        self::assertSame(['nebula_rs_loc'], $jsonLd->getIdentities(['website' => 'website', 'organization' => 'organization']));
        self::assertSame([], $jsonLd->getIdentities(['website' => 'website']));
        self::assertSame([], $jsonLd->getIdentities(null));
    }
}
