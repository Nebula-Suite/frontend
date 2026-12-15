<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/**
 * Stand-in for the Nebula admin interface the category form plugins target.
 * Mirrors the signature in Nebula-Admin; only loaded when the real one is absent.
 */
interface DefinitionResolverInterface
{
    /**
     * @param string $type
     * @param string $id
     * @return array<string, mixed>
     */
    public function resolve(string $type, string $id): array;

    /**
     * @param string|null $type
     * @param string|null $id
     * @return void
     */
    public function clearCache(?string $type = null, ?string $id = null): void;
}
