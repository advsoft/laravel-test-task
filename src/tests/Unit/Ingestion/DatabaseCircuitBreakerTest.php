<?php

declare(strict_types=1);

namespace Tests\Unit\Ingestion;

use App\Ingestion\DatabaseCircuitBreaker;
use Tests\TestCase;

final class DatabaseCircuitBreakerTest extends TestCase
{
    public function test_failure_blocks_attempts_until_the_cooldown_elapses(): void
    {
        config(['trade_ledger.ingestion.db_circuit_cooldown_ms' => 50]);

        $circuit = app(DatabaseCircuitBreaker::class);

        $this->assertTrue($circuit->allowsAttempt());

        $circuit->recordFailure();

        $this->assertFalse($circuit->allowsAttempt());
        $this->assertGreaterThan(0, $circuit->remainingCooldownMs());

        usleep(60_000);

        $this->assertTrue($circuit->allowsAttempt());

        $circuit->recordSuccess();

        $this->assertTrue($circuit->allowsAttempt());
        $this->assertSame(0, $circuit->remainingCooldownMs());
    }
}
