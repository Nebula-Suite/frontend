<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use DOMDocument;

/**
 * Names of the containers and blocks that module layout files declare for one theme.
 *
 * The stripper uses it to judge `<move>` instructions, whose element and destination are often
 * declared in another file.
 */
class ElementIndex
{
    /**
     * @param array<string, true> $containers
     * @param array<string, true> $blocks
     * @param array<string, true> $keptBlocks Blocks that survive the strip anywhere
     */
    public function __construct(
        private readonly array $containers = [],
        private readonly array $blocks = [],
        private readonly array $keptBlocks = []
    ) {
    }

    /**
     * Index the declarations in a set of layout XML documents.
     *
     * @param iterable<string> $sources Layout XML strings
     * @param array<string, true> $keptBlocks
     * @return self
     */
    public static function fromXml(iterable $sources, array $keptBlocks = []): self
    {
        $containers = [];
        $blocks = [];
        foreach ($sources as $xml) {
            $document = new DOMDocument();
            if ($xml === '' || !@$document->loadXML($xml)) {
                continue;
            }
            foreach ($document->getElementsByTagName('container') as $node) {
                $name = $node->getAttribute('name');
                if ($name !== '') {
                    $containers[$name] = true;
                }
            }
            foreach ($document->getElementsByTagName('block') as $node) {
                $name = $node->getAttribute('name');
                if ($name !== '') {
                    $blocks[$name] = true;
                }
            }
        }

        return new self($containers, $blocks, $keptBlocks);
    }

    /**
     * @param string $name
     * @return bool
     */
    public function isContainer(string $name): bool
    {
        return isset($this->containers[$name]);
    }

    /**
     * @param string $name
     * @return bool
     */
    public function isBlock(string $name): bool
    {
        return isset($this->blocks[$name]) && !isset($this->containers[$name]);
    }

    /**
     * @param string $name
     * @return bool
     */
    public function isKeptBlock(string $name): bool
    {
        return isset($this->keptBlocks[$name]);
    }
}
