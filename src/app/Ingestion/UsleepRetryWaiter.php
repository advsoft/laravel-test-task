<?php

declare(strict_types=1);

namespace App\Ingestion;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;

final class UsleepRetryWaiter implements RetryWaiter
{
    public function waitUntil(DateTimeInterface $retryAt): void
    {
        $until = CarbonImmutable::instance(DateTimeImmutable::createFromInterface($retryAt))->utc();
        $remainingMicroseconds = (int) CarbonImmutable::now('UTC')->diffInMicroseconds($until, false);

        if ($remainingMicroseconds <= 0) {
            return;
        }

        usleep($remainingMicroseconds);
    }
}
