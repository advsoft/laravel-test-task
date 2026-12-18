<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\KafkaTopicSubscriber;
use Illuminate\Console\Command;

final class ConsumeTradeRetries extends Command
{
    protected $signature = 'trades:retry';

    protected $description = 'Subscribe to mt5.trade-events.retry. Task 2 applies each message.';

    public function handle(KafkaTopicSubscriber $subscriber): int
    {
        $subscriber->listen(
            (string) config('trade_ledger.topics.retry'),
            (string) config('trade_ledger.retry_consumer_group'),
        );

        return self::SUCCESS;
    }
}
