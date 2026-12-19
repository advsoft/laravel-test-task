<?php

declare(strict_types=1);

namespace App\Ingestion;

use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\MessageDeserializer;
use Junges\Kafka\Message\ConsumedMessage;

final class RawBodyDeserializer implements MessageDeserializer
{
    public function deserialize(ConsumerMessage $message): ConsumerMessage
    {
        $body = $message->getBody();

        return new ConsumedMessage(
            topicName: $message->getTopicName(),
            partition: $message->getPartition(),
            headers: $message->getHeaders(),
            body: $body === null ? '' : (string) $body,
            key: $message->getKey(),
            offset: $message->getOffset(),
            timestamp: $message->getTimestamp(),
        );
    }
}
