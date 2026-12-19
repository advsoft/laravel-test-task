<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Simulation\TradeSimulator;
use Illuminate\Console\Command;

final class SimulateTrades extends Command
{
    protected $signature = 'trades:simulate
        {--count=500 : Number of messages to publish}
        {--duplicate-rate=0.05 : Fraction of messages that are re-sent}
        {--reorder-rate=0.05 : Fraction of lifecycles whose close is sent before the open}
        {--malformed-rate=0.02 : Fraction of messages that are poison}
        {--seed= : RNG seed; the same seed republishes the same keys and bodies}';

    protected $description = 'Publish simulated MT5 trade events to Kafka.';

    public function handle(TradeSimulator $simulator): int
    {
        $count = (int) $this->option('count');
        $seedOption = $this->option('seed');
        $seed = is_string($seedOption) && $seedOption !== ''
            ? (int) $seedOption
            : random_int(1, 2_147_483_647);

        $summary = $simulator->run(
            $count,
            (float) $this->option('duplicate-rate'),
            (float) $this->option('reorder-rate'),
            (float) $this->option('malformed-rate'),
            $seed,
        );

        $this->info('Published '.$summary['published'].' messages.');
        $this->line('Duplicates: '.$summary['duplicates']);
        $this->line('Reorders: '.$summary['reorders']);
        $this->line('Malformed: '.$summary['malformed']);
        $this->line('Seed: '.$summary['seed']);

        return self::SUCCESS;
    }
}
