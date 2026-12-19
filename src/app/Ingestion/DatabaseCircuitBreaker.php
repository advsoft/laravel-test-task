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
        if ($this->openedAt === null) {
            return true;
        }

        $elapsedMs = (microtime(true) - $this->openedAt) * 1000;

        return $elapsedMs >= $this->config->dbCircuitCooldownMs();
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
