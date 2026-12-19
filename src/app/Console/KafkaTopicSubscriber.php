<?php

declare(strict_types=1);

namespace App\Console;

use App\Ingestion\RawBodyDeserializer;
use Junges\Kafka\Contracts\Handler;
use Junges\Kafka\Facades\Kafka;

/**
 * Joins a consumer group with manual commits. The library stops the loop on SIGTERM
 * after the current message is handled.
 */
final class KafkaTopicSubscriber
{
    public function listen(string $topic, string $group, Handler $handler): void
    {
        Kafka::consumer(topics: [$topic], groupId: $group)
            ->withHandler($handler)
            ->withDeserializer(new RawBodyDeserializer)
            ->withAutoCommit(false)
            ->build()
            ->consume();
    }
}
