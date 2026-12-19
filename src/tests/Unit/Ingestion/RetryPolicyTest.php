<?php

declare(strict_types=1);

namespace Tests\Unit\Ingestion;

use App\Ingestion\RetryPolicy;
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

    public function test_delay_doubles_without_jitter(): void
    {
        config(['trade_ledger.retry.jitter_ratio' => '0']);
        config(['trade_ledger.retry.base_delay_ms' => 200]);

        $policy = app(RetryPolicy::class);

        $this->assertSame(200, $policy->delayMs(1));
        $this->assertSame(400, $policy->delayMs(2));
        $this->assertSame(800, $policy->delayMs(3));
        $this->assertSame(1600, $policy->delayMs(4));
    }

    public function test_delay_stays_within_jitter_bounds(): void
    {
        config(['trade_ledger.retry.jitter_ratio' => '0.20']);
        config(['trade_ledger.retry.base_delay_ms' => 200]);

        $policy = app(RetryPolicy::class);
        $delay = $policy->delayMs(1);

        $this->assertGreaterThanOrEqual(160, $delay);
        $this->assertLessThanOrEqual(240, $delay);
    }

    private function queryException(string $sqlState): QueryException
    {
        $previous = new PDOException('db error');
        $previous->errorInfo = [$sqlState, 0, 'db error'];

        return new QueryException('pgsql', 'select 1', [], $previous);
    }
}
