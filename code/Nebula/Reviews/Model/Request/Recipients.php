<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model\Request;

use Nebula\Reviews\Model\ResourceModel\OptOut;

/**
 * Who gets an order's request: the buyer and, for a B2B order, each company admin (owner
 * 2026-11-02). One email per distinct address; opted out addresses drop out.
 */
class Recipients
{
    /**
     * @param string $buyerEmail
     * @param string $buyerName
     * @param array<string, string> $admins email => name
     * @param list<string> $optedOut normalized addresses
     * @return array<string, string> normalized email => name
     */
    public function resolve(string $buyerEmail, string $buyerName, array $admins, array $optedOut): array
    {
        $recipients = [];
        foreach ([$buyerEmail => $buyerName] + $admins as $email => $name) {
            $key = OptOut::normalize((string) $email);
            if ($key === '' || isset($recipients[$key]) || in_array($key, $optedOut, true)) {
                continue;
            }
            $recipients[$key] = $name;
        }

        return $recipients;
    }
}
