<?php

/**
 * Copyright © Siteation. All rights reserved.
 */

declare(strict_types=1);

namespace Nebula\Reviews\Cron;

use Nebula\Reviews\Model\Request\Processor;
use Nebula\Reviews\Model\ResourceModel\RequestQueue;

/**
 * Sends the review requests that fell due, oldest first, a bounded batch per run.
 */
class SendReviewRequests
{
    private const BATCH = 100;

    /**
     * @param RequestQueue $queue
     * @param Processor $processor
     */
    public function __construct(
        private readonly RequestQueue $queue,
        private readonly Processor $processor
    ) {
    }

    /**
     * @return void
     */
    public function execute(): void
    {
        foreach ($this->queue->due(gmdate('Y-m-d H:i:s'), self::BATCH) as $row) {
            $this->processor->process($row);
        }
    }
}
