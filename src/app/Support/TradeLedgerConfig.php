<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final class TradeLedgerConfig
{
    public function loginAttemptsPerMinute(): int
    {
        return $this->positiveInt('api.login_attempts_per_minute');
    }

    public function positionsPerPage(): int
    {
        return $this->positiveInt('api.positions_per_page');
    }

    public function positionsMaxPerPage(): int
    {
        return $this->positiveInt('api.positions_max_per_page');
    }

    private function positiveInt(string $key): int
    {
        $value = config('trade_ledger.'.$key);

        if (! is_int($value) || $value < 1) {
            throw new RuntimeException("Config [trade_ledger.{$key}] must be a positive integer.");
        }

        return $value;
    }
}
