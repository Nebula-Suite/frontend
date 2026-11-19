<?php

declare(strict_types=1);

namespace Nebula\Seo\Canonical\Api;

/**
 * Proposes the canonical URL of the page being rendered. Register an implementation in the
 * `providers` argument of Nebula\Seo\Canonical\Model\CanonicalManager (etc/frontend/di.xml) instead
 * of writing a canonical page asset yourself: the manager prints exactly one canonical per page.
 */
interface CanonicalProviderInterface
{
    /**
     * @return CanonicalCandidate|null Null when the current page is not one this provider handles.
     */
    public function getCandidate(): ?CanonicalCandidate;
}
