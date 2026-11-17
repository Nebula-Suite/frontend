<?php

declare(strict_types=1);

namespace Nebula\CspUtilities\Plugin;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\Response\Http;

/**
 * Keeps the CSP hashes a page registered while rendering alongside its full page cache entry.
 *
 * `DynamicCollector` lives for one request. A full page cache hit never renders the template,
 * so nothing registers a hash and the response carries a header without the page's inline
 * `<style>` and `<script>` allowances. Core replays them for `block_html` only
 * (`Magento\Csp\Model\BlockCache`); nothing does it for the page.
 *
 * The built-in cache stores the response headers with the content, and it saves before the CSP
 * header is written, so a header set here travels with exactly that entry: a hit replays what
 * its miss produced, and the entry's tags and lifetime invalidate it. Nothing is shared across
 * pages. The transport header is removed again before the response is sent.
 *
 * Varnish needs none of this: it caches the finished CSP header.
 */
class PageCachePolicies
{
    public const HEADER = 'X-Nebula-Csp-Dynamic';

    public function __construct(
        private readonly DynamicCollector $dynamicCollector
    ) {
    }

    /**
     * Attach the page's dynamic fetch policies to the response for the duration of the save.
     *
     * @param Kernel $subject
     * @param callable $proceed
     * @param Http $response
     * @return void
     */
    public function aroundProcess(Kernel $subject, callable $proceed, Http $response): void
    {
        $policies = [];
        foreach ($this->dynamicCollector->collect() as $policy) {
            if ($policy instanceof FetchPolicy && ($policy->getHashes() || $policy->getHostSources())) {
                $policies[] = [
                    'id' => $policy->getId(),
                    'hosts' => $policy->getHostSources(),
                    'hashes' => $policy->getHashes(),
                ];
            }
        }

        if ($policies !== []) {
            $response->setHeader(self::HEADER, base64_encode(json_encode($policies, JSON_THROW_ON_ERROR)), true);
        }

        try {
            $proceed($response);
        } finally {
            $response->clearHeader(self::HEADER);
        }
    }

    /**
     * Register the policies a cached response was stored with, and strip the transport header.
     *
     * @param Kernel $subject
     * @param Http|false $result
     * @return Http|false
     */
    public function afterLoad(Kernel $subject, $result)
    {
        if (!$result instanceof Http) {
            return $result;
        }

        $header = $result->getHeader(self::HEADER);
        if (!$header) {
            return $result;
        }

        $result->clearHeader(self::HEADER);
        $decoded = json_decode((string) base64_decode($header->getFieldValue(), true), true);
        foreach (is_array($decoded) ? $decoded : [] as $data) {
            if (!isset($data['id'], $data['hosts'], $data['hashes'])) {
                continue;
            }
            $this->dynamicCollector->add(
                new FetchPolicy($data['id'], false, $data['hosts'], [], false, false, false, [], $data['hashes'])
            );
        }

        return $result;
    }
}
