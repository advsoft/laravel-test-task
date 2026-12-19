<?php

declare(strict_types=1);

namespace Tests\Unit\Ingestion;

use App\Support\TradeLedgerConfig;
use Tests\TestCase;

final class RetryTopicMappingTest extends TestCase
{
    public function test_each_attempt_maps_to_its_delay_topic(): void
    {
        $config = app(TradeLedgerConfig::class);

        $this->assertSame(4, $config->retryDelayStepCount());
        $this->assertSame('mt5.trade-events.retry.1', $config->retryTopicForAttempt(1));
        $this->assertSame('mt5.trade-events.retry.2', $config->retryTopicForAttempt(2));
        $this->assertSame('mt5.trade-events.retry.3', $config->retryTopicForAttempt(3));
        $this->assertSame('mt5.trade-events.retry.4', $config->retryTopicForAttempt(4));
        $this->assertSame(
            [
                'mt5.trade-events.retry.1',
                'mt5.trade-events.retry.2',
                'mt5.trade-events.retry.3',
                'mt5.trade-events.retry.4',
            ],
            $config->retryTopics(),
        );
        $this->assertSame('trade-ledger-retry-1', $config->retryConsumerGroupForStep(1));
        $this->assertSame('trade-ledger-retry-4', $config->retryConsumerGroupForStep(4));
    }
}
