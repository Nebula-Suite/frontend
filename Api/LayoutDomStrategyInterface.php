<?php

declare(strict_types=1);

namespace Nebula\LayoutStrip\Api;

use DOMDocument;

/**
 * Special-case treatment for one module layout file, applied after the generic strip.
 *
 * Register an implementation in the `strategies` argument of
 * `Nebula\LayoutStrip\Model\StripRules`, keyed by module name and file name.
 */
interface LayoutDomStrategyInterface
{
    /**
     * Adjust the stripped layout document.
     *
     * @param DOMDocument $document Layout XML after the generic strip
     * @return DOMDocument
     */
    public function apply(DOMDocument $document): DOMDocument;
}
