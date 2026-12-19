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

## API docs

In `local`, Scramble serves the docs at http://localhost:8080/docs/api and the OpenAPI document at http://localhost:8080/docs/api.json. Other environments, including production, get `403`. Import `docs/openapi.json` into Postman. After route or resource changes:

```bash
docker compose exec app php artisan scramble:export
cp src/storage/app/openapi.json docs/openapi.json
```

## API login

Seeded users are `demo1@example.com`, `demo2@example.com` and `demo3@example.com`, password `password`. `demo1` owns MT5 logins `5012345`, `5012346` and `5012347`. `{account}` in the API is `trading_accounts.id`, not the login. On a fresh database the first account id is `1`.

```bash
curl -s -X POST http://localhost:8080/api/login \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json' \
  -d '{"email":"demo1@example.com","password":"password"}'
```

## Checks

```bash
docker compose exec app php artisan test
docker compose exec app vendor/bin/phpstan analyse
```
