# Trade Ledger

Laravel 13 service that ingests MT5 trade events from Kafka and serves account balances through a Sanctum API. The application lives in `src/`. Compose, Docker files, and docs stay at the repo root.

## Start

On macOS, make the Postgres init script executable before the first start:

```bash
chmod +x docker/postgres/init/01-test-db.sh
```

```bash
docker compose up -d
```

The first start runs `init` (copies `.env`, installs PHP dependencies, generates the app key and Reverb keys, migrates and seeds) and `kafka-init` (creates the Kafka topics).

| Service | Address |
| --- | --- |
| App | http://localhost:8080 |
| Kafka UI | http://localhost:8081 |
| Reverb | `localhost:8082` |
| Postgres (from the host) | 127.0.0.1:54320 |

Postgres is published on `127.0.0.1:54320` on purpose, so local tools such as pgAdmin can connect during development. The host already uses 5432–5434, so the published port is 54320, and the bind is loopback only. Kafka is not published. The app, consumers, and Kafka UI use `kafka:9092` on the Compose network. App containers use `postgres:5432` there too. Redis is only reachable inside that network.

pgAdmin, from the host: host `127.0.0.1`, port `54320`, database `trade_ledger`, user `trade_ledger`, password `trade_ledger`. `trade_ledger_test` is the test database.

## Stop and reset

```bash
docker compose down
docker compose down -v
```

`down` keeps the Postgres and Kafka volumes. `down -v` deletes them. The next `up` creates `trade_ledger`, `trade_ledger_test` and the Kafka topics again.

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

## Simulate and verify

Kafka UI is at http://localhost:8081. Publish a mixed stream, then check balances against the ledger:

```bash
docker compose exec app php artisan trades:simulate --count=500 --seed=42
docker compose exec app php artisan ledger:verify
```

`trades:simulate` uses the seeded MT5 logins. `--seed` reproduces the same keys and bodies, including `event_id`, position tickets and `occurred_at`. Replaying that seed on a database that already applied those events is a no-op because of `events_inbox`. Malformed messages land on `mt5.trade-events.dlq`. Consumer lag should drain to 0 after the two ingest replicas catch up.

To simulate a database outage, stop Postgres first, then publish. Ingest lag should drain into `mt5.trade-events.retry.1` and the later delay topics. Start Postgres again before you want those retries applied. After pulling this change, run `docker compose up -d` so `kafka-init` can create the new topics; `docker compose down -v` if you also want the old `mt5.trade-events.retry` topic gone:

```bash
docker compose stop postgres
docker compose exec app php artisan trades:simulate --count=500 --seed=99
docker compose start postgres
```

## Pricing quotes

There is no live legacy pricing service. In `local`, `POST /_fake/legacy-pricing` returns the Appendix A2 success fixture. `.env.example` points `TRADE_LEDGER_PRICING_ENDPOINT` at `http://web/_fake/legacy-pricing`.

```bash
docker compose exec app curl -sS -D - \
  -X POST http://web/_fake/legacy-pricing \
  -H 'Content-Type: text/xml; charset=utf-8' \
  --data '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body/></soap:Envelope>'
```

The response is HTTP `200` with `Content-Type: text/xml; charset=utf-8` and the success fixture body (`EURUSD` bid `1.08430`, `XAUUSD` bid `2651.20`).

```bash
docker compose exec app php artisan pricing:quotes EURUSD XAUUSD
docker compose exec app php artisan pricing:quotes EURUSD XAUUSD
```

The second call within 5 seconds is served from Redis. The table `source` column shows `soap` or `cache` for each pair. That column is optional for the brief and is only for debugging and testing. The fake endpoint logs one `Fake legacy pricing request` line for the pair of calls. The command exits non-zero if a requested symbol is missing from the response. SOAP Fault handling is covered by tests.

## Summary performance data

```bash
docker compose exec app php artisan positions:seed-history
docker compose exec app php artisan ledger:verify
docker compose exec app php artisan perf:explain-summary 1 2026-11-19 2026-12-19
```

`positions:seed-history` inserts closed positions in SQL (default 1,000,000 rows, 5,000 accounts). Extra accounts belong to `perf@example.com` with password `password`. Re-running the command appends more history. Keep the summary index migration last if you need to roll it back for a before/after `EXPLAIN`. Details are in `docs/performance.md`.

## Positions widget

In `local`, open http://localhost:8080/portal. Log in with `demo1@example.com` and password `password`. Account id `1` is MT5 login `5012345` on a fresh database. The page mounts `<positions-table>`, which loads open positions from the API and updates live over Reverb. If the socket drops, the widget polls every 5 seconds. The widget requests `per_page=10` and walks every page so the table can show every open position. That loop is there to save time: this slice has no paginator UI.

`trades:simulate` is a mixed Kafka stream: it opens and closes trades on every demo login, so rows rarely stay on this table. To watch the widget change, publish one event for the portal account:

```bash
docker compose exec app php artisan trades:open --account=1 --comment='portal demo'
docker compose exec app php artisan trades:close --account=1
```

`trades:open` publishes `position.opened` and waits until ingest marks the position open. `trades:close` publishes `position.closed` for the newest open ticket on that account, or for a ticket you pass: `php artisan trades:close 12 --account=1`. Optional flags include `--symbol`, `--side`, `--volume`, `--price` and `--comment`.

## Checks

```bash
docker compose exec app php artisan test
docker compose exec app vendor/bin/phpstan analyse
```
