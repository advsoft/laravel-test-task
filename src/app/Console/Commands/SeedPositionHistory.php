<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Performance\PositionHistorySeeder;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class SeedPositionHistory extends Command
{
    protected $signature = 'positions:seed-history
        {--rows=1000000 : Closed positions to insert}
        {--accounts=5000 : Accounts that receive the history}
        {--symbols=30 : Distinct symbols to use}
        {--months=24 : Spread closed_at over this many months}
        {--chunk=100000 : Rows inserted per statement}
        {--seed=42 : RNG seed for reproducible history}
        {--skip-vacuum : Skip VACUUM ANALYZE after the insert}';

    protected $description = 'Insert closed position history in SQL for summary performance tests.';

    public function handle(PositionHistorySeeder $seeder): int
    {
        try {
            $seeder->seed(
                $this->positiveOption('rows'),
                $this->positiveOption('accounts'),
                $this->positiveOption('symbols'),
                $this->positiveOption('months'),
                $this->positiveOption('chunk'),
                $this->intOption('seed'),
                ! $this->option('skip-vacuum'),
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Seeded closed position history.');

        return self::SUCCESS;
    }

    private function positiveOption(string $name): int
    {
        $value = $this->intOption($name);

        if ($value < 1) {
            throw new InvalidArgumentException("--{$name} must be a positive integer.");
        }

        return $value;
    }

    private function intOption(string $name): int
    {
        $value = $this->option($name);

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        throw new InvalidArgumentException("--{$name} must be an integer.");
    }
}
