<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Model;

/**
 * The public author line of a review: the nickname, or "Name at Company" when the review was
 * written by a member of a B2B company. The "at" phrase is translated per store view.
 */
class AuthorName
{
    /**
     * @param string $nickname
     * @param string|null $companyName the company stored on the review at submit
     * @return string
     */
    public function format(string $nickname, ?string $companyName): string
    {
        $nickname = trim($nickname);
        $companyName = trim((string) $companyName);
        if ($companyName === '') {
            return $nickname;
        }
        if ($nickname === '') {
            return $companyName;
        }

        return (string) __('%1 at %2', $nickname, $companyName);
    }
}
