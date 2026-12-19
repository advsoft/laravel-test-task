<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\DlqReason;
use App\Exceptions\DatabaseUnavailableException;
use App\Exceptions\PoisonMessageException;
use App\Support\TradeLedgerConfig;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Junges\Kafka\Contracts\Consumer;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\Handler;
use Throwable;

final class RetryMessageHandler implements Handler
{
    public function __construct(
        private readonly AppliesTradeEvents $processor,
        private readonly RetryPolicy $retryPolicy,
        private readonly PublishesRetries $retryPublisher,
        private readonly DeadLetterPublisher $deadLetterPublisher,
        private readonly DatabaseCircuitBreaker $circuitBreaker,
        private readonly RetryWaiter $retryWaiter,
        private readonly TradeLedgerConfig $config,
    ) {}

    public function __invoke(ConsumerMessage $message, Consumer $consumer): void
    {
        $raw = $this->rawBody($message);
        $correlationId = $this->header($message, KafkaHeaders::CORRELATION_ID) ?? $this->correlationId($raw);
        $attempts = $this->attempts($message);

        $retryAt = $this->retryAt($message);

        if ($retryAt !== null) {
            $this->retryWaiter->waitUntil($retryAt);
        }

        try {
            $payload = TradeEventPayload::fromJson($raw);

            if (! $this->circuitBreaker->allowsAttempt()) {
                $this->advanceFailedAttempt(
                    $message,
                    $consumer,
                    $correlationId,
                    $attempts,
                    new DatabaseUnavailableException,
                );

                return;
            }

            $outcome = $this->processor->process($payload);
            $this->circuitBreaker->recordSuccess();
            $consumer->commit($message);
            $this->log($message, $correlationId, $outcome->value);
        } catch (PoisonMessageException $exception) {
            $this->deadLetterPublisher->publish($message, $exception->reason(), $exception, $attempts);
            $consumer->commit($message);
            $this->log($message, $correlationId, $exception->reason()->value);
        } catch (Throwable $exception) {
            if ($this->retryPolicy->isTransient($exception)) {
                if ($this->retryPolicy->isUnavailable($exception)) {
                    $this->circuitBreaker->recordFailure();
                    DB::disconnect();
                }

                $this->advanceFailedAttempt($message, $consumer, $correlationId, $attempts, $exception);

                return;
            }

            $this->deadLetterPublisher->publish($message, DlqReason::ProcessingError, $exception, $attempts);
            $consumer->commit($message);
            $this->log($message, $correlationId, DlqReason::ProcessingError->value);
        }
    }

    private function advanceFailedAttempt(
        ConsumerMessage $message,
        Consumer $consumer,
        string $correlationId,
        int $attempts,
        Throwable $exception,
    ): void {
        $nextAttempts = $attempts + 1;

        if ($nextAttempts >= $this->retryPolicy->maxAttempts()) {
            $this->deadLetterPublisher->publish(
                $message,
                DlqReason::RetriesExhausted,
                $exception,
                $nextAttempts,
            );
            $consumer->commit($message);
            $this->log($message, $correlationId, DlqReason::RetriesExhausted->value);

            return;
        }

        $nextRetryAt = CarbonImmutable::now('UTC')->addMilliseconds($this->retryPolicy->delayMs($nextAttempts));
        $this->retryPublisher->publish($message, $nextAttempts, $nextRetryAt);
        $consumer->commit($message);
        $this->log($message, $correlationId, 'retry');
    }

    private function rawBody(ConsumerMessage $message): string
    {
        $body = $message->getBody();

        return is_string($body) ? $body : (string) $body;
    }

    private function attempts(ConsumerMessage $message): int
    {
        $value = $this->header($message, KafkaHeaders::ATTEMPTS);

        if ($value !== null && preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        return 1;
    }

    private function retryAt(ConsumerMessage $message): ?CarbonImmutable
    {
        $value = $this->header($message, KafkaHeaders::RETRY_AT);

        if ($value === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function header(ConsumerMessage $message, string $name): ?string
    {
        $value = $message->getHeaders()[$name] ?? null;

        if (is_string($value) && $value !== '') {
            return $value;
        }

        if (is_int($value)) {
            return (string) $value;
        }

        return null;
    }

    private function correlationId(string $raw): string
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return (string) Str::uuid();
        }

        if (is_array($decoded) && isset($decoded['event_id']) && is_string($decoded['event_id']) && $decoded['event_id'] !== '') {
            return $decoded['event_id'];
        }

        return (string) Str::uuid();
    }

    private function log(ConsumerMessage $message, string $correlationId, string $outcome): void
    {
        Log::channel($this->config->ingestionLogChannel())->info('trade event retry processed', [
            'correlation_id' => $correlationId,
            'partition' => $message->getPartition(),
            'offset' => $message->getOffset(),
            'outcome' => $outcome,
        ]);
    }
}
