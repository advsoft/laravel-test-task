<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class TradeLedgerConfig
{
    public function loginAttemptsPerMinute(): int
    {
        return $this->positiveInt('api.login_attempts_per_minute');
    }

    public function positionsPerPage(): int
    {
        return $this->positiveInt('api.positions_per_page');
    }

    public function positionsMaxPerPage(): int
    {
        return $this->positiveInt('api.positions_max_per_page');
    }

    public function eventsTopic(): string
    {
        return $this->nonEmptyString('topics.events');
    }

    public function retryTopic(): string
    {
        return $this->nonEmptyString('topics.retry');
    }

    public function dlqTopic(): string
    {
        return $this->nonEmptyString('topics.dlq');
    }

    public function consumerGroup(): string
    {
        return $this->nonEmptyString('consumer_group');
    }

    public function retryConsumerGroup(): string
    {
        return $this->nonEmptyString('retry_consumer_group');
    }

    public function retryMaxAttempts(): int
    {
        return $this->positiveInt('retry.max_attempts');
    }

    public function retryBaseDelayMs(): int
    {
        return $this->positiveInt('retry.base_delay_ms');
    }

    public function retryJitterRatio(): string
    {
        $value = config('trade_ledger.retry.jitter_ratio');

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || preg_match('/^\d+(\.\d+)?$/', $value) !== 1) {
            throw new RuntimeException('Config [trade_ledger.retry.jitter_ratio] must be a non-negative decimal.');
        }

        return $value;
    }

    public function ingestionLogChannel(): string
    {
        return $this->nonEmptyString('ingestion.log_channel');
    }

    public function dbCircuitCooldownMs(): int
    {
        return $this->positiveInt('ingestion.db_circuit_cooldown_ms');
    }

    private function positiveInt(string $key): int
    {
        $value = config('trade_ledger.'.$key);

        if (! is_int($value) || $value < 1) {
            throw new RuntimeException("Config [trade_ledger.{$key}] must be a positive integer.");
        }

        return $value;
    }

    private function nonEmptyString(string $key): string
    {
        $value = config('trade_ledger.'.$key);

        if (! is_string($value) || $value === '') {
            throw new RuntimeException("Config [trade_ledger.{$key}] must be a non-empty string.");
        }

        return $value;
    }
}
