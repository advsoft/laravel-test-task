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

    public function summaryDefaultDays(): int
    {
        return $this->positiveInt('api.summary_default_days');
    }

    public function summaryMaxDays(): int
    {
        return $this->positiveInt('api.summary_max_days');
    }

    public function eventsTopic(): string
    {
        return $this->nonEmptyString('topics.events');
    }

    public function retryDelayStepCount(): int
    {
        $steps = $this->retryMaxAttempts() - 1;

        if ($steps < 1) {
            throw new RuntimeException('Config [trade_ledger.retry.max_attempts] must allow at least one delay step.');
        }

        $topics = config('trade_ledger.topics.retry');
        $groups = config('trade_ledger.retry_consumer_groups');

        if (! is_array($topics) || ! is_array($groups) || count($topics) !== $steps || count($groups) !== $steps) {
            throw new RuntimeException('Config [trade_ledger.topics.retry] and [trade_ledger.retry_consumer_groups] must define one entry per delay step.');
        }

        return $steps;
    }

    public function retryTopicForStep(int $step): string
    {
        $this->assertRetryStep($step);

        return $this->nonEmptyString('topics.retry.'.$step);
    }

    public function retryTopicForAttempt(int $attempts): string
    {
        return $this->retryTopicForStep($attempts);
    }

    /**
     * @return list<string>
     */
    public function retryTopics(): array
    {
        $topics = [];

        for ($step = 1; $step <= $this->retryDelayStepCount(); $step++) {
            $topics[] = $this->retryTopicForStep($step);
        }

        return $topics;
    }

    public function dlqTopic(): string
    {
        return $this->nonEmptyString('topics.dlq');
    }

    public function consumerGroup(): string
    {
        return $this->nonEmptyString('consumer_group');
    }

    public function retryConsumerGroupForStep(int $step): string
    {
        $this->assertRetryStep($step);

        return $this->nonEmptyString('retry_consumer_groups.'.$step);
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

    public function pricingEndpoint(): string
    {
        return $this->nonEmptyString('pricing.endpoint');
    }

    public function pricingConnectTimeoutSeconds(): int
    {
        return $this->positiveInt('pricing.connect_timeout_seconds');
    }

    public function pricingTimeoutSeconds(): int
    {
        return $this->positiveInt('pricing.timeout_seconds');
    }

    public function pricingCacheStore(): string
    {
        return $this->nonEmptyString('pricing.cache_store');
    }

    public function pricingCacheTtlSeconds(): int
    {
        return $this->positiveInt('pricing.cache_ttl_seconds');
    }

    public function pricingLockTtlSeconds(): int
    {
        $ttl = $this->positiveInt('pricing.lock_ttl_seconds');
        $minimum = $this->pricingConnectTimeoutSeconds() + $this->pricingTimeoutSeconds();

        if ($ttl <= $minimum) {
            throw new RuntimeException(
                'Config [trade_ledger.pricing.lock_ttl_seconds] must be greater than the connect and request timeouts combined.',
            );
        }

        return $ttl;
    }

    public function pricingLockWaitSeconds(): int
    {
        $wait = $this->positiveInt('pricing.lock_wait_seconds');
        $minimum = $this->pricingConnectTimeoutSeconds() + $this->pricingTimeoutSeconds();

        if ($wait <= $minimum) {
            throw new RuntimeException(
                'Config [trade_ledger.pricing.lock_wait_seconds] must be greater than the connect and request timeouts combined.',
            );
        }

        return $wait;
    }

    public function positionsWidgetPerPage(): int
    {
        $perPage = $this->positiveInt('frontend.positions_widget_per_page');
        $maxPerPage = $this->positionsMaxPerPage();

        if ($perPage > $maxPerPage) {
            throw new RuntimeException(
                'Config [trade_ledger.frontend.positions_widget_per_page] must not exceed the positions API maximum.',
            );
        }

        return $perPage;
    }

    public function positionsPollIntervalMs(): int
    {
        return $this->positiveInt('frontend.positions_poll_interval_ms');
    }

    public function reverbPublicHost(): string
    {
        return $this->nonEmptyString('frontend.reverb_public_host');
    }

    public function reverbPublicPort(): int
    {
        return $this->positiveInt('frontend.reverb_public_port');
    }

    public function reverbPublicScheme(): string
    {
        $scheme = $this->nonEmptyString('frontend.reverb_public_scheme');

        if ($scheme !== 'http' && $scheme !== 'https') {
            throw new RuntimeException('Config [trade_ledger.frontend.reverb_public_scheme] must be http or https.');
        }

        return $scheme;
    }

    public function reverbAppKey(): string
    {
        $key = config('reverb.apps.apps.0.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Config [reverb.apps.apps.0.key] must be a non-empty string.');
        }

        return $key;
    }

    private function assertRetryStep(int $step): void
    {
        $steps = $this->retryDelayStepCount();

        if ($step < 1 || $step > $steps) {
            throw new RuntimeException("Retry delay step [{$step}] must be between 1 and {$steps}.");
        }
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
