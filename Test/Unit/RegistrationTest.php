<?php

declare(strict_types=1);

namespace Nebula\CheckoutStoreInfo\Test\Unit;

use Magento\Framework\Component\ComponentRegistrar;
use PHPUnit\Framework\TestCase;

class RegistrationTest extends TestCase
{
    public function testModuleIsRegistered(): void
    {
        require_once dirname(__DIR__, 2) . '/registration.php';

        $registrar = new ComponentRegistrar();
        $paths = $registrar->getPaths(ComponentRegistrar::MODULE);

        self::assertArrayHasKey('Nebula_CheckoutStoreInfo', $paths);
        self::assertSame(
            realpath(dirname(__DIR__, 2)),
            realpath($paths['Nebula_CheckoutStoreInfo'])
        );
    }
}
