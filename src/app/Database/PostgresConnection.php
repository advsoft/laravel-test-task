<?php

declare(strict_types=1);

namespace App\Database;

use Closure;
use Illuminate\Database\PostgresConnection as BasePostgresConnection;
use Illuminate\Database\QueryException;
use PDO;
use Throwable;

final class PostgresConnection extends BasePostgresConnection
{
    /**
     * Do not spend a second connect timeout retrying a connection that never opened.
     * A dropped live connection still reconnects once.
     *
     * @param  string  $query
     * @param  array<int, mixed>  $bindings
     */
    protected function tryAgainIfCausedByLostConnection(QueryException $e, $query, $bindings, Closure $callback)
    {
        if (! $this->hasEstablishedPdo()) {
            throw $e;
        }

        return parent::tryAgainIfCausedByLostConnection($e, $query, $bindings, $callback);
    }

    /**
     * @throws Throwable
     */
    protected function handleBeginTransactionException(Throwable $e): void
    {
        if (! $this->hasEstablishedPdo()) {
            throw $e;
        }

        parent::handleBeginTransactionException($e);
    }

    private function hasEstablishedPdo(): bool
    {
        return $this->getRawPdo() instanceof PDO;
    }
}
