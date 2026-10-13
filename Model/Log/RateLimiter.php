<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Log;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Config\ConfigOptionsListConstants;

/**
 * A fixed window counter per client, so one browser cannot flood the log.
 *
 * The client key is a keyed hash of the address, kept only in the cache for one window and never
 * written to the log (owner decision 5). Keyed with the install's crypt key, so the short IPv4
 * space cannot be reversed from the cache alone.
 */
class RateLimiter
{
    public const LIMIT = 10;
    public const WINDOW_SECONDS = 60;
    private const KEY_PREFIX = 'nebula_consent_log_rate_';

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /** Counts this hit; false once the client is over the limit for the current window. */
    public function allow(string $clientAddress, ?int $now = null): bool
    {
        $window = intdiv($now ?? time(), self::WINDOW_SECONDS);
        $secret = (string) $this->deploymentConfig->get(ConfigOptionsListConstants::CONFIG_PATH_CRYPT_KEY);
        $key = self::KEY_PREFIX . hash_hmac('sha256', $clientAddress . '|' . $window, $secret);

        $count = (int) $this->cache->load($key) + 1;
        if ($count > self::LIMIT) {
            return false;
        }
        $this->cache->save((string) $count, $key, [], self::WINDOW_SECONDS);

        return true;
    }
}
