<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\DlqReason;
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

final class IngestMessageHandler implements Handler
{
    public function __construct(
        private readonly AppliesTradeEvents $processor,
        private readonly RetryPolicy $retryPolicy,
        private readonly PublishesRetries $retryPublisher,
        private readonly DeadLetterPublisher $deadLetterPublisher,
        private readonly DatabaseCircuitBreaker $circuitBreaker,
        private readonly TradeLedgerConfig $config,
    ) {}

    public function __invoke(ConsumerMessage $message, Consumer $consumer): void
    {
        $raw = $this->rawBody($message);
        $correlationId = $this->correlationId($raw);
        $message = $message->withHeaders([
            ...$message->getHeaders(),
            KafkaHeaders::CORRELATION_ID => $correlationId,
        ]);

        try {
            $payload = TradeEventPayload::fromJson($raw);

            if (! $this->circuitBreaker->allowsAttempt()) {
                $this->publishRetry($message);
                $consumer->commit($message);
                $this->log($message, $correlationId, 'retry');

                return;
            }

            $outcome = $this->processor->process($payload);
            $this->circuitBreaker->recordSuccess();
            $consumer->commit($message);
            $this->log($message, $correlationId, $outcome->value);
        } catch (PoisonMessageException $exception) {
            $this->deadLetterPublisher->publish($message, $exception->reason(), $exception, 0);
            $consumer->commit($message);
            $this->log($message, $correlationId, $exception->reason()->value);
        } catch (Throwable $exception) {
            if ($this->retryPolicy->isTransient($exception)) {
                if ($this->retryPolicy->isUnavailable($exception)) {
                    $this->circuitBreaker->recordFailure();
                    DB::disconnect();
                }

                $this->publishRetry($message);
                $consumer->commit($message);
                $this->log($message, $correlationId, 'retry');

                return;
            }

            $this->deadLetterPublisher->publish($message, DlqReason::ProcessingError, $exception, 0);
            $consumer->commit($message);
            $this->log($message, $correlationId, DlqReason::ProcessingError->value);
        }
    }

    private function publishRetry(ConsumerMessage $message): void
    {
        $retryAt = CarbonImmutable::now('UTC')->addMilliseconds($this->retryPolicy->delayMs(1));
        $this->retryPublisher->publish($message, 1, $retryAt);
    }

    private function rawBody(ConsumerMessage $message): string
    {
        $body = $message->getBody();

        return is_string($body) ? $body : (string) $body;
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
        Log::channel($this->config->ingestionLogChannel())->info('trade event processed', [
            'correlation_id' => $correlationId,
            'partition' => $message->getPartition(),
            'offset' => $message->getOffset(),
            'outcome' => $outcome,
        ]);
    }
}
