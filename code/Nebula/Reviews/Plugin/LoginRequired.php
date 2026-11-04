<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Plugin;

use Magento\Review\Helper\Data;

/**
 * Login required (owner, 2026-11-02), whatever `catalog/review/allow_guest` says. Magento asks this
 * helper in three places: the form template (sign in link instead of the form), the review
 * controller's dispatch (a guest post goes to the login page unsaved) and the GraphQL
 * createProductReview resolver (a guest gets an authorization error). Saying "no" here covers all
 * three; Observer\RejectGuestReview is the backstop on the save itself.
 */
class LoginRequired
{
    /**
     * @param mixed $result
     */
    public function afterGetIsGuestAllowToWrite(Data $subject, $result): bool
    {
        return false;
    }
}
