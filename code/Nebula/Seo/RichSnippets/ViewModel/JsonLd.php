<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\ViewModel;

use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Seo\RichSnippets\Model\Config;
use Nebula\Seo\RichSnippets\Model\Schema\SchemaBuilderInterface;

/**
 * Turns the schema codes a layout block lists into encoded JSON-LD documents, one per type.
 */
class JsonLd implements ArgumentInterface
{
    public const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;

    /**
     * @param array<string, SchemaBuilderInterface> $builders keyed by schema code (etc/di.xml)
     */
    public function __construct(
        private readonly Config $config,
        private readonly array $builders = []
    ) {
    }

    /**
     * @param array<int|string, string>|mixed $codes the block's `schemas` argument
     * @return list<string> JSON documents, safe to print inside a script element
     */
    public function getDocuments(mixed $codes): array
    {
        if (!is_array($codes) || !$this->config->isEnabled()) {
            return [];
        }

        $documents = [];
        foreach ($codes as $code) {
            $builder = $this->builders[(string) $code] ?? null;
            if (!$builder instanceof SchemaBuilderInterface) {
                continue;
            }
            $node = $builder->build();
            if ($node === null || $node === []) {
                continue;
            }
            $json = self::encode($node);
            if ($json !== null) {
                $documents[] = $json;
            }
        }

        return $documents;
    }

    /**
     * The full page cache tags of the listed types: what a builder implementing IdentityInterface names
     * (the Organization's locations). Block\JsonLd puts them on the page, so saving that data purges it.
     *
     * @param array<int|string, string>|mixed $codes the block's `schemas` argument
     * @return list<string>
     */
    public function getIdentities(mixed $codes): array
    {
        if (!is_array($codes)) {
            return [];
        }

        $identities = [];
        foreach ($codes as $code) {
            $builder = $this->builders[(string) $code] ?? null;
            if ($builder instanceof IdentityInterface) {
                array_push($identities, ...array_values($builder->getIdentities()));
            }
        }

        return array_values(array_unique($identities));
    }

    /**
     * Adds `@context` and encodes. JSON_HEX_TAG writes `<` and `>` as < and >, so a value
     * can never close the script element.
     *
     * @param array<string, mixed> $node
     */
    public static function encode(array $node): ?string
    {
        $json = json_encode(['@context' => 'https://schema.org'] + $node, self::JSON_FLAGS);

        return $json === false ? null : $json;
    }
}
