<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\ViewModel;

/**
 * Stand-in for the factory Magento generates at runtime, so tests can type-hint
 * against it. Only loaded when no generated class exists.
 */
class ThemeConfigFactory
{
    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data = []): ThemeConfig
    {
        throw new \LogicException('Replace this factory with a stub in the test.');
    }
}
