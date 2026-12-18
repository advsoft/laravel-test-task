<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\KafkaTopicSubscriber;
use Illuminate\Console\Command;

final class ConsumeTradeEvents extends Command
{
    protected $signature = 'trades:consume';

    protected $description = 'Subscribe to mt5.trade-events. Task 2 applies each message.';

    public function handle(KafkaTopicSubscriber $subscriber): int
    {
        $subscriber->listen(
            (string) config('trade_ledger.topics.events'),
            (string) config('trade_ledger.consumer_group'),
        );

        return self::SUCCESS;
    }
}
