<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use Nebula\Reviews\Model\ResourceModel\OptOut;

/**
 * The signed opt out link in a request email. The key is an HMAC of the address under the
 * install's crypt key, so a link cannot be forged for someone else's address.
 */
class OptOutLink
{
    public const ROUTE = 'nebula_reviews/request/optout';

    /**
     * @param EncryptorInterface $encryptor
     * @param UrlInterface $url
     */
    public function __construct(
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $url
    ) {
    }

    /**
     * @param string $email
     * @param int $storeId
     * @return string
     */
    public function build(string $email, int $storeId): string
    {
        $email = OptOut::normalize($email);

        return $this->url->getUrl(self::ROUTE, [
            '_scope' => $storeId,
            '_nosid' => true,
            '_query' => ['email' => $email, 'key' => $this->key($email)],
        ]);
    }

    /**
     * @param string $email
     * @param string $key
     * @return bool
     */
    public function isValid(string $email, string $key): bool
    {
        return $email !== '' && $key !== '' && hash_equals($this->key(OptOut::normalize($email)), $key);
    }

    /**
     * @param string $email normalized
     * @return string
     */
    private function key(string $email): string
    {
        return $this->encryptor->hash('nebula_reviews_optout|' . $email);
    }
}
