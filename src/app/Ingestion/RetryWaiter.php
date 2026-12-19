<?php

declare(strict_types=1);

namespace App\Ingestion;

use DateTimeInterface;

interface RetryWaiter
{
    public function waitUntil(DateTimeInterface $retryAt): void;
}
