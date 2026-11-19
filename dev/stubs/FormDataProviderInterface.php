<?php

declare(strict_types=1);

namespace Nebula\Component\Api\V1;

/** Stand-in for the interface of nebula/admin, which the rootless PHPStan harness does not install. */
interface FormDataProviderInterface
{
    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array;
}
