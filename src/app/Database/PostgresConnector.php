<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector as BasePostgresConnector;

final class PostgresConnector extends BasePostgresConnector
{
    /**
     * One connect attempt. Laravel would otherwise retry a lost connection here
     * and turn a 1 s DNS timeout into two seconds per probe while Postgres is down.
     *
     * @param  string  $dsn
     * @param  array<string, mixed>  $config
     * @param  array<int, mixed>  $options
     */
    public function createConnection($dsn, array $config, array $options)
    {
        [$username, $password] = [
            $config['username'] ?? null, $config['password'] ?? null,
        ];

        return $this->createPdoConnection(
            $dsn, $username, $password, $options
        );
    }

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
