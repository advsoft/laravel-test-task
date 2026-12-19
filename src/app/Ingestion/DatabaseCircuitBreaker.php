<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Support\TradeLedgerConfig;

final class DatabaseCircuitBreaker
{
    private ?float $openedAt = null;

    public function __construct(private readonly TradeLedgerConfig $config) {}

    public function allowsAttempt(): bool
    {
        return $this->remainingCooldownMs() === 0;
    }

    public function remainingCooldownMs(): int
    {
        if ($this->openedAt === null) {
            return 0;
        }

        $elapsedMs = (microtime(true) - $this->openedAt) * 1000;
        $remainingMs = $this->config->dbCircuitCooldownMs() - $elapsedMs;

        if ($remainingMs <= 0) {
            return 0;
        }

        return (int) ceil($remainingMs);
    }

    public function recordSuccess(): void
    {
        $this->openedAt = null;
    }

    public function recordFailure(): void
    {
        $this->openedAt = microtime(true);
    }
}
