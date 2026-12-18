<?php

declare(strict_types=1);

namespace App\Console;

use Junges\Kafka\Contracts\Consumer;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Facades\Kafka;

/**
 * Joins a consumer group and waits. The library stops the loop on SIGTERM.
 * Task 2 replaces the empty handler.
 */
final class KafkaTopicSubscriber
{
    public function listen(string $topic, string $group): void
    {
        Kafka::consumer(topics: [$topic], groupId: $group)
            ->withHandler(static function (ConsumerMessage $message, Consumer $consumer): void {
                unset($message, $consumer);
            })
            ->withAutoCommit()
            ->build()
            ->consume();
    }
}
