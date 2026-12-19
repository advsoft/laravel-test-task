<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\KafkaTopicSubscriber;
use App\Ingestion\RetryMessageHandler;
use App\Support\TradeLedgerConfig;
use Illuminate\Console\Command;

final class ConsumeTradeRetries extends Command
{
    protected $signature = 'trades:retry';

    protected $description = 'Consume mt5.trade-events.retry and apply due messages.';

    public function handle(
        KafkaTopicSubscriber $subscriber,
        RetryMessageHandler $handler,
        TradeLedgerConfig $config,
    ): int {
        $subscriber->listen(
            $config->retryTopic(),
            $config->retryConsumerGroup(),
            $handler,
        );

        return self::SUCCESS;
    }
}
