<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Rewrites one module layout file so it keeps handle structure and drops everything that renders markup.
 *
 * Containers, handle updates, removals, body and html attributes and head metadata stay. Blocks,
 * UI components and head assets go, unless a block is named as kept.
 */
class LayoutXmlStripper
{
    private const HEAD_KEPT = ['title' => true, 'meta' => true, 'attribute' => true, 'remove' => true];

    private const SHELL_ATTRIBUTES = ['class', 'template'];

    /** @var array<string, true>|true Block references that keep SHELL_ATTRIBUTES, true for all */
    private array|bool $shellAttributeBlocks = [];

    /**
     * Strip a layout XML string.
     *
     * Input that does not parse is returned unchanged, so Magento reports the error against the real file.
     *
     * @param string $xml
     * @param array<string, true> $keptBlocks Block names that survive in this file
     * @param ElementIndex $index Declarations across all module layout files of the theme
     * @param array<string, true>|true $shellAttributeBlocks Block references that keep `class` and
     *        `template`, true for every reference in the file
     * @return string
     */
    public function strip(
        string $xml,
        array $keptBlocks,
        ElementIndex $index,
        array|bool $shellAttributeBlocks = []
    ): string {
        $document = $this->load($xml);
        if ($document === null) {
            return $xml;
        }
        $this->stripDocument($document, $keptBlocks, $index, $shellAttributeBlocks);

        return (string) $document->saveXML();
    }

    /**
     * Parse layout XML the way the stripper writes it back.
     *
     * @param string $xml
     * @return DOMDocument|null
     */
    public function load(string $xml): ?DOMDocument
    {
        $document = new DOMDocument();
        $document->preserveWhiteSpace = false;
        $document->formatOutput = true;
        if (trim($xml) === '' || !@$document->loadXML($xml)) {
            return null;
        }

        return $document;
    }

    /**
     * Strip a parsed layout document in place.
     *
     * @param DOMDocument $document
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @param array<string, true>|true $shellAttributeBlocks
     * @return void
     */
    public function stripDocument(
        DOMDocument $document,
        array $keptBlocks,
        ElementIndex $index,
        array|bool $shellAttributeBlocks = []
    ): void {
        $root = $document->documentElement;
        if ($root === null) {
            return;
        }
        $this->dropComments($root);
        $this->shellAttributeBlocks = $shellAttributeBlocks;

        try {
            if ($root->nodeName === 'page') {
                $this->stripPage($root, $keptBlocks, $index);
                return;
            }
            $this->stripBody($root, $keptBlocks, $index);
        } finally {
            $this->shellAttributeBlocks = [];
        }
    }

    /**
     * Drop only the head assets of a parsed layout document; structure and blocks stay.
     *
     * @param DOMDocument $document
     * @return void
     */
    public function stripAssets(DOMDocument $document): void
    {
        $root = $document->documentElement;
        if ($root === null || $root->nodeName !== 'page') {
            return;
        }
        $this->dropComments($root);
        foreach ($this->childElements($root) as $child) {
            if ($child->nodeName === 'head') {
                $this->stripHead($child);
            }
        }
    }

    /**
     * @param DOMElement $page
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return void
     */
    private function stripPage(DOMElement $page, array $keptBlocks, ElementIndex $index): void
    {
        foreach ($this->childElements($page) as $child) {
            switch ($child->nodeName) {
                case 'update':
                case 'html':
                    break;
                case 'head':
                    $this->stripHead($child);
                    break;
                case 'body':
                    $this->stripBody($child, $keptBlocks, $index);
                    break;
                default:
                    $page->removeChild($child);
            }
        }
    }

    /**
     * @param DOMElement $head
     * @return void
     */
    private function stripHead(DOMElement $head): void
    {
        foreach ($this->childElements($head) as $child) {
            if (!isset(self::HEAD_KEPT[$child->nodeName])) {
                $head->removeChild($child);
            }
        }
    }

    /**
     * Strip the children of `<body>` or a `<layout>` root.
     *
     * @param DOMElement $body
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return void
     */
    private function stripBody(DOMElement $body, array $keptBlocks, ElementIndex $index): void
    {
        foreach ($this->childElements($body) as $child) {
            if ($child->nodeName === 'attribute' && $body->nodeName === 'body') {
                continue;
            }
            $this->stripStructural($child, $keptBlocks, $index);
        }
    }

    /**
     * Apply the instruction rules to one element below body level; removes it when it does not survive.
     *
     * @param DOMElement $element
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return void
     */
    private function stripStructural(DOMElement $element, array $keptBlocks, ElementIndex $index): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }
        $keep = match ($element->nodeName) {
            'update', 'remove' => true,
            'container' => $this->stripContainer($element, $keptBlocks, $index),
            'block' => isset($keptBlocks[$element->getAttribute('name')]),
            'referenceContainer' => $this->stripReferenceContainer($element, $keptBlocks, $index),
            'referenceBlock' => $this->stripReferenceBlock($element, $keptBlocks),
            'move' => $this->keepMove($element, $keptBlocks, $index),
            default => false,
        };
        if (!$keep) {
            $parent->removeChild($element);
        }
    }

    /**
     * Containers always stay; their children follow the same rules.
     *
     * @param DOMElement $container
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return bool
     */
    private function stripContainer(DOMElement $container, array $keptBlocks, ElementIndex $index): bool
    {
        foreach ($this->childElements($container) as $child) {
            $this->stripStructural($child, $keptBlocks, $index);
        }

        return true;
    }

    /**
     * A container reference stays while it still carries instructions or changes the container itself.
     *
     * @param DOMElement $reference
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return bool
     */
    private function stripReferenceContainer(DOMElement $reference, array $keptBlocks, ElementIndex $index): bool
    {
        foreach ($this->childElements($reference) as $child) {
            $this->stripStructural($child, $keptBlocks, $index);
        }
        if ($this->childElements($reference) !== []) {
            return true;
        }
        foreach ($reference->attributes ?? [] as $attribute) {
            if ($attribute->nodeName !== 'name') {
                return true;
            }
        }

        return false;
    }

    /**
     * A block reference survives as a removal shell, whole when the block is kept, or as a shell
     * carrying kept child blocks or, when opted in, its `class` and `template`.
     *
     * @param DOMElement $reference
     * @param array<string, true> $keptBlocks
     * @return bool
     */
    private function stripReferenceBlock(DOMElement $reference, array $keptBlocks): bool
    {
        $name = $reference->getAttribute('name');
        if (strtolower($reference->getAttribute('remove')) === 'true') {
            $this->reduceToShell($reference, ['name', 'remove']);
            foreach ($this->childElements($reference) as $child) {
                $reference->removeChild($child);
            }
            return true;
        }
        if (isset($keptBlocks[$name])) {
            return true;
        }

        $carried = false;
        foreach ($this->childElements($reference) as $child) {
            if ($child->nodeName === 'block' && isset($keptBlocks[$child->getAttribute('name')])) {
                $carried = true;
                continue;
            }
            $reference->removeChild($child);
        }
        $swapped = [];
        if ($this->shellAttributeBlocks === true || isset($this->shellAttributeBlocks[$name])) {
            $swapped = array_values(array_filter(
                self::SHELL_ATTRIBUTES,
                static fn (string $attribute): bool => $reference->hasAttribute($attribute)
            ));
        }
        if ($carried || $swapped !== []) {
            $this->reduceToShell($reference, ['name', ...$swapped]);
            return true;
        }

        return false;
    }

    /**
     * A move stays when it relocates a container or kept block somewhere other than a stripped block.
     *
     * @param DOMElement $move
     * @param array<string, true> $keptBlocks
     * @param ElementIndex $index
     * @return bool
     */
    private function keepMove(DOMElement $move, array $keptBlocks, ElementIndex $index): bool
    {
        $element = $move->getAttribute('element');
        $destination = $move->getAttribute('destination');
        $isKept = static fn (string $name): bool => isset($keptBlocks[$name]) || $index->isKeptBlock($name);

        $movable = $index->isContainer($element) || $isKept($element);
        $destinationGone = $index->isBlock($destination) && !$isKept($destination);

        return $movable && !$destinationGone;
    }

    /**
     * @param DOMElement $element
     * @param list<string> $allowed Attribute names to keep
     * @return void
     */
    private function reduceToShell(DOMElement $element, array $allowed): void
    {
        $names = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $names[] = $attribute->nodeName;
        }
        foreach ($names as $attributeName) {
            if (!in_array($attributeName, $allowed, true)) {
                $element->removeAttribute($attributeName);
            }
        }
    }

    /**
     * Snapshot of the element children, safe to iterate while removing.
     *
     * @param DOMNode $node
     * @return list<DOMElement>
     */
    private function childElements(DOMNode $node): array
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $child;
            }
        }

        return $children;
    }

    /**
     * Comments in module files often describe the markup that is gone; they would only mislead.
     *
     * @param DOMNode $node
     * @return void
     */
    private function dropComments(DOMNode $node): void
    {
        $comments = [];
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $comments[] = $child;
                continue;
            }
            $this->dropComments($child);
        }
        foreach ($comments as $comment) {
            $node->removeChild($comment);
        }
    }
}
