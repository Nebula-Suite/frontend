<?php

declare(strict_types=1);

namespace Nebula\Seo\SitemapRobots\Model\RobotsTxt;

use Magento\Framework\HTTP\ClientFactory;

/**
 * Asks a Sitemap URL whether it answers 200, for the warning under the robots.txt preview.
 */
class UrlCheck
{
    private const TIMEOUT = 5;

    public function __construct(
        private readonly ClientFactory $clientFactory
    ) {
    }

    /**
     * Null when the URL answers 200, otherwise what went wrong in one line.
     */
    public function problem(string $url): ?string
    {
        $client = $this->clientFactory->create();
        $client->setTimeout(self::TIMEOUT);

        try {
            $client->get($url);
        } catch (\Exception $e) {
            return (string) __('No answer: %1', $e->getMessage());
        }

        $status = $client->getStatus();

        return $status === 200 ? null : (string) __('Answers HTTP %1', $status);
    }
}
