<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\DlqReason;
use App\Support\TradeLedgerConfig;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Serializers\NullSerializer;
use Throwable;

final class DeadLetterPublisher
{
    public function __construct(private readonly TradeLedgerConfig $config) {}

    public function publish(ConsumerMessage $original, DlqReason $reason, Throwable $exception, int $attempts): void
    {
        $headers = $original->getHeaders();
        $message = $exception->getMessage();

        if (mb_strlen($message) > KafkaHeaders::ERROR_MESSAGE_MAX_LENGTH) {
            $message = mb_substr($message, 0, KafkaHeaders::ERROR_MESSAGE_MAX_LENGTH);
        }

        Kafka::publishSync($this->config->dlqTopic())
            ->withSerializer(new NullSerializer)
            ->withKey($original->getKey())
            ->withBody($this->body($original))
            ->withHeaders([
                KafkaHeaders::DLQ_REASON => $reason->value,
                KafkaHeaders::ERROR_CLASS => $exception::class,
                KafkaHeaders::ERROR_MESSAGE => $message,
                KafkaHeaders::ATTEMPTS => (string) $attempts,
                KafkaHeaders::ORIGINAL_TOPIC => $this->header($headers, KafkaHeaders::ORIGINAL_TOPIC)
                    ?? (string) $original->getTopicName(),
                KafkaHeaders::ORIGINAL_PARTITION => $this->header($headers, KafkaHeaders::ORIGINAL_PARTITION)
                    ?? (string) $original->getPartition(),
                KafkaHeaders::ORIGINAL_OFFSET => $this->header($headers, KafkaHeaders::ORIGINAL_OFFSET)
                    ?? (string) $original->getOffset(),
                KafkaHeaders::CORRELATION_ID => $this->header($headers, KafkaHeaders::CORRELATION_ID) ?? '',
            ])
            ->send();
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function header(array $headers, string $name): ?string
    {
        $value = $headers[$name] ?? null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }

    private function body(ConsumerMessage $original): string
    {
        $body = $original->getBody();

        return is_string($body) ? $body : (string) $body;
    }
}
