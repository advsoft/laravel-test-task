<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\KafkaTopicSubscriber;
use App\Ingestion\IngestMessageHandler;
use App\Support\TradeLedgerConfig;
use Illuminate\Console\Command;

final class ConsumeTradeEvents extends Command
{
    protected $signature = 'trades:consume';

    protected $description = 'Consume mt5.trade-events and apply each message.';

    public function handle(
        KafkaTopicSubscriber $subscriber,
        IngestMessageHandler $handler,
        TradeLedgerConfig $config,
    ): int {
        $subscriber->listen(
            $config->eventsTopic(),
            $config->consumerGroup(),
            $handler,
        );

        return self::SUCCESS;
    }
}
