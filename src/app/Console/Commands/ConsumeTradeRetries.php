<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\KafkaTopicSubscriber;
use App\Ingestion\RetryMessageHandler;
use App\Support\TradeLedgerConfig;
use Illuminate\Console\Command;
use RuntimeException;

final class ConsumeTradeRetries extends Command
{
    protected $signature = 'trades:retry {step : Delay step to consume}';

    protected $description = 'Consume one mt5.trade-events.retry delay topic and apply due messages.';

    public function handle(
        KafkaTopicSubscriber $subscriber,
        RetryMessageHandler $handler,
        TradeLedgerConfig $config,
    ): int {
        $step = $this->step($config);

        $subscriber->listen(
            $config->retryTopicForStep($step),
            $config->retryConsumerGroupForStep($step),
            $handler,
        );

        return self::SUCCESS;
    }

    private function step(TradeLedgerConfig $config): int
    {
        $value = $this->argument('step');

        if (preg_match('/^[1-9]\d*$/', $value) !== 1) {
            throw new RuntimeException('Retry delay step must be a positive integer.');
        }

        $step = (int) $value;
        $steps = $config->retryDelayStepCount();

        if ($step > $steps) {
            throw new RuntimeException("Retry delay step [{$step}] must be between 1 and {$steps}.");
        }

        return $step;
    }
}
