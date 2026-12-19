<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Support\TradeLedgerConfig;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Serializers\NullSerializer;

final class RetryPublisher implements PublishesRetries
{
    public function __construct(private readonly TradeLedgerConfig $config) {}

    public function publish(ConsumerMessage $original, int $attempts, DateTimeInterface $retryAt): void
    {
        $headers = $this->baseHeaders($original);
        $headers[KafkaHeaders::ATTEMPTS] = (string) $attempts;
        $headers[KafkaHeaders::RETRY_AT] = CarbonImmutable::instance(
            DateTimeImmutable::createFromInterface($retryAt),
        )->utc()->format('Y-m-d\TH:i:s.v\Z');

        $this->send($original, $attempts, $headers);
    }

    /**
     * @param  array<string, mixed>  $headers
     */
    private function send(ConsumerMessage $original, int $attempts, array $headers): void
    {
        Kafka::publishSync($this->config->retryTopicForAttempt($attempts))
            ->withSerializer(new NullSerializer)
            ->withKey($original->getKey())
            ->withBody($this->body($original))
            ->withHeaders($this->stringHeaders($headers))
            ->send();
    }

    /**
     * @return array<string, string>
     */
    private function baseHeaders(ConsumerMessage $original): array
    {
        $headers = $original->getHeaders();

        return [
            KafkaHeaders::ORIGINAL_TOPIC => $this->header($headers, KafkaHeaders::ORIGINAL_TOPIC)
                ?? (string) $original->getTopicName(),
            KafkaHeaders::ORIGINAL_PARTITION => $this->header($headers, KafkaHeaders::ORIGINAL_PARTITION)
                ?? (string) $original->getPartition(),
            KafkaHeaders::ORIGINAL_OFFSET => $this->header($headers, KafkaHeaders::ORIGINAL_OFFSET)
                ?? (string) $original->getOffset(),
            KafkaHeaders::CORRELATION_ID => $this->header($headers, KafkaHeaders::CORRELATION_ID)
                ?? '',
        ];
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

    /**
     * @param  array<array-key, mixed>  $headers
     * @return array<string, string>
     */
    private function stringHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            if (! is_string($name)) {
                continue;
            }

            if (is_string($value) || is_int($value) || is_float($value)) {
                $normalized[$name] = (string) $value;
            }
        }

        return $normalized;
    }

    private function body(ConsumerMessage $original): string
    {
        $body = $original->getBody();

        return is_string($body) ? $body : (string) $body;
    }
}
