<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Gcr;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Nebula\Reviews\Model\Gcr\ConsentGate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConsentGateTest extends TestCase
{
    /** @return array<string, array{bool, bool, bool}> */
    public static function cases(): array
    {
        return [
            'module on, enabled' => [true, true, true],
            'module on, disabled for the store' => [true, false, false],
            'module not installed' => [false, true, false],
        ];
    }

    #[DataProvider('cases')]
    public function testGatesOnlyWhileTheConsentModuleRuns(bool $installed, bool $enabled, bool $gated): void
    {
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturnCallback(fn (string $name): bool => $installed && $name === 'Nebula_CookieConsent');
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->with('nebula_cookie_consent/general/enabled', 'store', 4)->willReturn($enabled);

        self::assertSame($gated, (new ConsentGate($modules, $scopeConfig))->isGated(4));
    }
}
