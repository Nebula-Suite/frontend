<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Test\Unit\Stub;

use Nebula\LayoutStrip\Api\RuleProviderInterface;

/**
 * Rule provider with fixed rules, standing in for a module that reads configuration.
 */
class TestRuleProvider implements RuleProviderInterface
{
    /**
     * @param array<string, array<string, mixed>> $rules
     */
    public function __construct(private readonly array $rules)
    {
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getRules(): array
    {
        return $this->rules;
    }
}
