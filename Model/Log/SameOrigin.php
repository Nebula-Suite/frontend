<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\Log;

use Magento\Framework\App\Request\Http;

/**
 * CSRF guard for the record endpoint, which full page cached pages post to without a form key.
 *
 * A cross-site page cannot send `Content-Type: application/json` without a CORS preflight, which
 * this endpoint never answers, so requiring it stops plain cross-site form posts. Origin and
 * Sec-Fetch-Site, when the browser sends them, must also say same origin.
 */
class SameOrigin
{
    public function isSameOrigin(Http $request): bool
    {
        $type = strtolower(trim(explode(';', (string) $request->getHeader('Content-Type'))[0]));
        if ($type !== 'application/json') {
            return false;
        }
        $site = (string) $request->getHeader('Sec-Fetch-Site');
        if ($site !== '' && $site !== 'same-origin') {
            return false;
        }
        $origin = (string) $request->getHeader('Origin');
        if ($origin === '') {
            return true;
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);
        if (!is_string($host)) {
            return false;
        }

        // An origin without a port is on the scheme's default one, which the Host header omits too.
        return $port === null || $port === false
            ? strcasecmp($host, (string) $request->getHttpHost(true)) === 0
            : strcasecmp($host . ':' . $port, (string) $request->getHttpHost(false)) === 0;
    }
}
