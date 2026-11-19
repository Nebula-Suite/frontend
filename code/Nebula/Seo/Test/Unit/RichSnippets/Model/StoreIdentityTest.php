<?php
/**
 * Copyright © Siteation. All rights reserved.
 */
declare(strict_types=1);

namespace Nebula\Seo\Test\Unit\RichSnippets\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Seo\RichSnippets\Api\StoreDetailsInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\StoreIdentity;
use PHPUnit\Framework\TestCase;

class StoreIdentityTest extends TestCase
{
    public function testTheStructuredDataNameWinsOverTheStoreName(): void
    {
        self::assertSame('Garnica', $this->identity('Garnica', 'De Gouw Handelmaatschappij')->getName());
    }

    public function testAnEmptySettingFallsBackToTheStoreName(): void
    {
        self::assertSame('De Gouw Handelmaatschappij', $this->identity('', 'De Gouw Handelmaatschappij')->getName());
    }

    public function testWithoutAnyNameTheStoreViewNameIsUsed(): void
    {
        self::assertSame('Store view', $this->identity('', '')->getName());
    }

    private function identity(string $setting, string $detailsName): StoreIdentity
    {
        $scopeConfig = self::createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $path === Config::SECTION . '/organization/name' ? $setting : null
        );
        $storeDetails = self::createStub(StoreDetailsInterface::class);
        $storeDetails->method('getName')->willReturn($detailsName);
        $store = self::createStub(Store::class);
        $store->method('getFrontendName')->willReturn('Store view');
        $storeManager = self::createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new StoreIdentity($storeManager, $storeDetails, $scopeConfig, new Config($scopeConfig));
    }
}
