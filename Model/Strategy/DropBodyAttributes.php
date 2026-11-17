<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Model\Strategy;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Nebula\LayoutStrip\Api\LayoutDomStrategyInterface;

/**
 * Drops the `<body><attribute>` instructions the generic strip keeps.
 *
 * For files whose body attributes describe markup the theme replaces, such as the schema.org Product
 * itemscope that core catalog_product_view.xml puts on `<body>`.
 */
class DropBodyAttributes implements LayoutDomStrategyInterface
{
    /**
     * Remove every attribute instruction directly below `<body>`.
     *
     * @param DOMDocument $document Layout XML after the generic strip
     * @return DOMDocument
     */
    public function apply(DOMDocument $document): DOMDocument
    {
        $attributes = (new DOMXPath($document))->query('/page/body/attribute');
        foreach ($attributes === false ? [] : iterator_to_array($attributes) as $attribute) {
            if ($attribute instanceof DOMElement) {
                $attribute->parentNode?->removeChild($attribute);
            }
        }

        return $document;
    }
}
