# Trade Ledger

Laravel 13 service that ingests MT5 trade events from Kafka and serves account balances through a Sanctum API. The application lives in `src/`. Compose, Docker files, and docs stay at the repo root.

## Start

```bash
docker compose up -d
```

The first start runs `init` (copies `.env`, installs PHP dependencies, generates the app key, migrates and seeds) and `kafka-init` (creates the Kafka topics).

| Service | Address |
| --- | --- |
| App | http://localhost:8080 |
| Kafka UI | http://localhost:8081 |
| Postgres (from the host) | 127.0.0.1:54320 |

Postgres is published on `127.0.0.1:54320` on purpose, so local tools such as pgAdmin can connect during development. The host already uses 5432–5434, so the published port is 54320, and the bind is loopback only. Kafka is not published. The app, consumers, and Kafka UI use `kafka:9092` on the Compose network. App containers use `postgres:5432` there too. Redis is only reachable inside that network.

pgAdmin, from the host: host `127.0.0.1`, port `54320`, database `trade_ledger`, user `trade_ledger`, password `trade_ledger`. `trade_ledger_test` is the test database.

## Stop and reset

```bash
docker compose down
docker compose down -v
```

`down -v` deletes the Postgres volume. The next `up` creates `trade_ledger` and `trade_ledger_test` again.

## Checks

```bash
docker compose exec app php artisan test
docker compose exec app vendor/bin/phpstan analyse
```

## Windows bind mounts

The PHP services run as root (`user: "0:0"`) because a Windows bind mount is owned by root and the image user cannot write `storage` or `vendor`. php-fpm workers still run as the `app` user. Shell scripts in this repo use LF line endings; CRLF breaks them inside the containers.
