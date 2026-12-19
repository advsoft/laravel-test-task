<?php

declare(strict_types=1);

namespace Tests\Unit\Ingestion;

use App\Ingestion\RetryPolicy;
use App\Support\TradeLedgerConfig;
use Illuminate\Database\QueryException;
use PDOException;
use RuntimeException;
use Tests\TestCase;

final class RetryPolicyTest extends TestCase
{
    public function test_transient_sqlstates_are_classified_as_transient(): void
    {
        $policy = app(RetryPolicy::class);

        $this->assertTrue($policy->isTransient($this->queryException('40P01')));
        $this->assertTrue($policy->isTransient($this->queryException('40001')));
        $this->assertTrue($policy->isTransient($this->queryException('55P03')));
        $this->assertTrue($policy->isTransient($this->queryException('08006')));
        $this->assertTrue($policy->isTransient($this->queryException('57P01')));
        $this->assertTrue($policy->isTransient(new \PDOException(
            'SQLSTATE[08006] [7] connection to server at "postgres" failed: FATAL:  the database system is shutting down',
        )));
        $this->assertTrue($policy->isUnavailable($this->queryException('08006')));
        $this->assertTrue($policy->isUnavailable(new \PDOException(
            'SQLSTATE[08006] [7] could not translate host name "postgres" to address: Temporary failure in name resolution',
        )));
        $this->assertFalse($policy->isUnavailable($this->queryException('40P01')));
    }

    public function test_permanent_errors_are_not_transient(): void
    {
        $policy = app(RetryPolicy::class);

        $this->assertFalse($policy->isTransient($this->queryException('23505')));
        $this->assertFalse($policy->isTransient(new RuntimeException('boom')));
    }

    public function test_delay_grows_by_the_multiplier_without_jitter(): void
    {
        config(['trade_ledger.retry.jitter_ratio' => '0']);

        $policy = app(RetryPolicy::class);
        $base = app(TradeLedgerConfig::class)->retryBaseDelayMs();
        $steps = app(TradeLedgerConfig::class)->retryDelayStepCount();

        for ($attempt = 1; $attempt <= $steps; $attempt++) {
            $expected = $base * (RetryPolicy::DELAY_MULTIPLIER ** ($attempt - 1));
            $this->assertSame($expected, $policy->delayMs($attempt));
        }
    }

    public function test_delay_stays_within_jitter_bounds(): void
    {
        $policy = app(RetryPolicy::class);
        $config = app(TradeLedgerConfig::class);
        $base = $config->retryBaseDelayMs();
        $jitter = (float) $config->retryJitterRatio();
        $delay = $policy->delayMs(1);

        $this->assertGreaterThanOrEqual((int) round($base * (1 - $jitter)), $delay);
        $this->assertLessThanOrEqual((int) round($base * (1 + $jitter)), $delay);
    }

    private function queryException(string $sqlState): QueryException
    {
        $previous = new PDOException('db error');
        $previous->errorInfo = [$sqlState, 0, 'db error'];

        return new QueryException('pgsql', 'select 1', [], $previous);
    }
}
