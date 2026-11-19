<?php

declare(strict_types=1);

namespace Nebula\CookieConsent\Model\System;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;
use Nebula\CookieConsent\Model\UnknownCookies;

/**
 * The admin system message that the cookie scanner found names waiting for review. Shown only
 * where the queue screen exists (Nebula_Grid).
 */
class UnknownCookiesMessage implements MessageInterface
{
    private ?int $count = null;

    public function __construct(
        private readonly UnknownCookies $unknownCookies,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $url,
        private readonly ModuleManager $moduleManager
    ) {
    }

    /**
     * Changes with the count, so a new name shows the message again after it was dismissed.
     *
     * @return string
     */
    public function getIdentity(): string
    {
        return 'nebula_cookie_consent_free_unknown_cookies_' . $this->count();
    }

    /**
     * @return bool
     */
    public function isDisplayed(): bool
    {
        return $this->authorization->isAllowed('Nebula_CookieConsent::config')
            && $this->moduleManager->isEnabled('Nebula_Grid')
            && $this->count() > 0;
    }

    /**
     * @return string
     */
    public function getText(): string
    {
        return (string) __(
            'The cookie scanner found %1 cookie name(s) your cookie list does not declare. <a href="%2">Review unknown cookies</a>.',
            $this->count(),
            $this->url->getUrl('nebula_cookieconsent/unknowncookie/index')
        );
    }

    /**
     * @return int
     */
    public function getSeverity(): int
    {
        return self::SEVERITY_MAJOR;
    }

    private function count(): int
    {
        return $this->count ??= $this->unknownCookies->countNew();
    }
}
