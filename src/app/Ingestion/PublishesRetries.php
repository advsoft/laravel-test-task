<?php

declare(strict_types=1);

namespace App\Ingestion;

use DateTimeInterface;
use Junges\Kafka\Contracts\ConsumerMessage;

interface PublishesRetries
{
    public function publish(ConsumerMessage $original, int $attempts, DateTimeInterface $retryAt): void;

    public function republish(ConsumerMessage $original): void;
}
