<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Api;

/**
 * Supplies layout strip rules at build time, for modules whose kept blocks depend on configuration.
 *
 * Register an implementation in the `ruleProviders` argument of `Nebula\LayoutStrip\Model\StripRules`.
 * The rules layer over the di.xml rules, providers in key order, so a provider can add an entry or switch
 * one off with `false`. A provider runs once per process, when the first rule is queried.
 *
 * The contract is versioned by SCHEMA_VERSION and described in the package CHANGELOG.
 */
interface RuleProviderInterface
{
    /**
     * Version of the rule schema and of the report JSON built on it. It changes only with the CHANGELOG.
     */
    public const SCHEMA_VERSION = 1;

    /**
     * The rules to add, in the shape of the matching `StripRules` arguments.
     *
     * Allowed keys: `excludedFiles`, `keptBlocks`, `excludedFilePatterns`, `keptBlocksAnywhere`,
     * `keptShellAttributes`, `moduleModes` and `themeRules`. `strategies` cannot be provided, and unknown
     * keys are ignored.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getRules(): array;
}
