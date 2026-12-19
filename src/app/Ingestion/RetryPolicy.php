<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Support\NumericString;
use App\Support\TradeLedgerConfig;
use BcMath\Number;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Database\QueryException;
use PDOException;
use RedisException;
use Throwable;

final class RetryPolicy
{
    public const int DELAY_MULTIPLIER = 5;

    private const string CONNECTION_SQLSTATE_PREFIX = '08';

    /** @var list<string> */
    private const array TRANSIENT_SQLSTATES = [
        '40001',
        '40P01',
        '55P03',
        '57P01',
        '57P02',
        '57P03',
    ];

    public function __construct(
        private readonly TradeLedgerConfig $config,
        private readonly LostConnectionDetector $lostConnections,
        private readonly ConcurrencyErrorDetector $concurrencyErrors,
    ) {}

    public function maxAttempts(): int
    {
        return $this->config->retryMaxAttempts();
    }

    public function isTransient(Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if ($current instanceof RedisException) {
                return true;
            }

            if ($this->lostConnections->causedByLostConnection($current)) {
                return true;
            }

            if ($this->concurrencyErrors->causedByConcurrencyError($current)) {
                return true;
            }

            $sqlState = $this->sqlState($current);

            if ($sqlState !== null && $this->isTransientSqlState($sqlState)) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    public function isUnavailable(Throwable $exception): bool
    {
        $current = $exception;

        while ($current !== null) {
            if ($this->lostConnections->causedByLostConnection($current)) {
                return true;
            }

            $sqlState = $this->sqlState($current);

            if ($sqlState !== null && $this->isUnavailableSqlState($sqlState)) {
                return true;
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    public function delayMs(int $attempt): int
    {
        $base = $this->config->retryBaseDelayMs();
        $delay = $base * (self::DELAY_MULTIPLIER ** max(0, $attempt - 1));
        $jitterRatio = new Number(NumericString::of($this->config->retryJitterRatio()));

        if ($jitterRatio->compare(0) === 0) {
            return $delay;
        }

        $jitter = (float) (string) $jitterRatio;
        $factor = 1 + ((mt_rand() / mt_getrandmax()) * 2 - 1) * $jitter;

        return max(1, (int) round($delay * $factor));
    }

    private function isTransientSqlState(string $sqlState): bool
    {
        if ($this->isUnavailableSqlState($sqlState)) {
            return true;
        }

        return in_array($sqlState, self::TRANSIENT_SQLSTATES, true);
    }

    private function isUnavailableSqlState(string $sqlState): bool
    {
        if (str_starts_with($sqlState, self::CONNECTION_SQLSTATE_PREFIX)) {
            return true;
        }

        return in_array($sqlState, ['57P01', '57P02', '57P03'], true);
    }

    private function sqlState(Throwable $exception): ?string
    {
        if ($exception instanceof QueryException || $exception instanceof PDOException) {
            $state = $exception->errorInfo[0] ?? null;

            if (is_string($state) && $state !== '') {
                return $state;
            }
        }

        $code = $exception->getCode();

        if (is_string($code) && preg_match('/^[0-9A-Z]{5}$/', $code) === 1) {
            return $code;
        }

        if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $exception->getMessage(), $matches) === 1) {
            return $matches[1];
        }

        return null;
    }
}
