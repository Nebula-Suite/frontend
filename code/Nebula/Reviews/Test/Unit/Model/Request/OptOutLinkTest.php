<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Test\Unit\Model\Request;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\UrlInterface;
use Nebula\Reviews\Model\Request\OptOutLink;
use PHPUnit\Framework\TestCase;

class OptOutLinkTest extends TestCase
{
    public function testKeyIsBoundToTheNormalizedAddress(): void
    {
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $data): string => hash('sha256', $data));
        $link = new OptOutLink($encryptor, $this->createMock(UrlInterface::class));
        $key = hash('sha256', 'nebula_reviews_optout|ann@example.com');

        self::assertTrue($link->isValid(' Ann@Example.com', $key));
        self::assertFalse($link->isValid('bob@example.com', $key));
        self::assertFalse($link->isValid('ann@example.com', ''));
    }
}
