<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector as BasePostgresConnector;

final class PostgresConnector extends BasePostgresConnector
{
    /**
     * @param  array<string, mixed>  $config
     */
    protected function getDsn(array $config): string
    {
        $dsn = parent::getDsn($config);
        $timeout = $config['connect_timeout'] ?? null;

        if (is_int($timeout) && $timeout > 0) {
            return $dsn.';connect_timeout='.$timeout;
        }

        if (is_string($timeout) && preg_match('/^[1-9]\d*$/', $timeout) === 1) {
            return $dsn.';connect_timeout='.$timeout;
        }

        return $dsn;
    }
}
