<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Seo\RichSnippets\Model\Schema;

/**
 * Builds one schema.org node for the current page. The view model adds `@context` and encodes it.
 *
 * A builder must only use data that is the same for every visitor of the page: the page is stored
 * in the full page cache and served to guests and logged-in customers alike.
 */
interface SchemaBuilderInterface
{
    /**
     * @return array<string, mixed>|null the node with its `@type`, or null to print nothing
     */
    public function build(): ?array;
}
