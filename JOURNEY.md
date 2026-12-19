# Task 6: PHP Controller code review

Started from this one) A lot of comments actually, added a modified sample in docs/review/code-review-result.php.

# Rules, Docs, Plans

Wrote `docs/ai/` (requirements, spec, architecture, task plans) and pointed `.cursor/rules/` at it. Decisions live there, and they can change if implementation turns something up. `docs/performance.md` and `docs/frontend-migration.md` come later, with Task 4 and Task 5. Drafted with Cursor, then checked in discussion.

# Project & Infrastructure stub

Laravel lives in `src/`. `trades:consume` and `trades:retry` only join their groups until Task 2. Postgres for pgAdmin is `127.0.0.1:54320` because this machine already uses 5432–5434; containers use `postgres:5432`. Kafka is not published; Kafka UI is on port 8081. PHP services run as the image `app` user (uid 1000) so bind mounts stay writable on Linux/WSL.

# Task 1

Domain schema and models for clients, MT5 accounts, open/closed positions, and an append-only ledger (DB trigger plus model guards). Sanctum login and read APIs for balance, paginated open positions with optional symbol filter, and a shared JSON error shape. Owners only: policy returns 404 for other users' accounts; money and prices stay decimal strings end-to-end. Seeded demo users and feature tests; summary endpoint left for Task 4.

Scramble generates OpenAPI from the existing routes. Local UI is `/docs/api`; `docs/openapi.json` is the Postman import. A document transformer writes the shared error envelope and maps account `403` to `404`. Docs routes stay local-only; production gets `403`.

# Task 2

Kafka consumers apply each trade in one DB transaction and lock the trading account with `SELECT ... FOR UPDATE`. Duplicate `event_id`s are ignored via `events_inbox`, with the ledger and position unique keys as a backstop. A close that arrives before its open still credits profit; the later open only fills the missing open fields.

Transient failures go to `mt5.trade-events.retry` with exponential backoff. After 5 attempts the message goes to the DLQ. The retry consumer republishes messages that are not due yet, so a later due event is not blocked; that busy-loop is a known limitation, and delay topics are the planned fix. Unknown logins and currency mismatches are treated as poison and dead-lettered.

Tests were hitting the demo database until `phpunit.xml` also set the DB name in `<server>`. After review I made `--seed` reproduce simulate payloads, added handler tests for the poison account cases, and put `RetryPublisher` behind an interface.

Stopping Postgres made each consumer wait about 32 seconds per message before retry, because DNS for `postgres` failed slowly and Laravel retried the connection. Connect timeout, a short DNS timeout, and a circuit breaker now move later messages to retry without waiting on the database.

# Task 3

HTTP client for legacy `GetQuotes`, mapped to `Quote` DTOs with bid and ask kept as the exact XML strings. Faults, timeouts, connection errors, transport errors and malformed bodies throw `PricingUnavailableException`. Quotes are cached per symbol for 5 seconds; a miss takes sorted per-symbol fill locks, re-reads the cache, and calls SOAP once for whatever is still missing. That lock is only for the cache fill, not the Task 2 balance lock.

Assumptions: the request is `GetQuotes` with one `Symbol` child per symbol in `urn:legacy-pricing:v1`, `SOAPAction` is `urn:legacy-pricing:v1/GetQuotes`, and a Fault is taken from the body even if HTTP is not 500. Rejected `SoapClient` / `ext-soap` (no WSDL, extension not in the image). Floating profit is out of scope.

No live endpoint. Local-only `POST /_fake/legacy-pricing` serves the success fixture so `pricing:quotes` can run against the stack; faults stay in tests with `Http::fake()`. The command's `source` column is optional and only for debugging and testing. Cursor drafted the client, cache, tests and docs; I checked the mapping against Appendix A2, ran tests and Larastan, and ran `pricing:quotes` twice against the fake.

# Task 4

`GET /api/accounts/{account}/summary` aggregates closed positions per symbol. `positions:seed-history` loaded 1,000,221 closed rows in 58 seconds; `ledger:verify` passed. A partial covering index on `(trading_account_id, closed_at) INCLUDE (symbol, volume, profit) WHERE status = 'closed'` turned the summary into an Index Only Scan with `Heap Fetches: 0`. Before and after plans are in `docs/performance.md`.

Assumptions: the range is half-open UTC `[from, to)`; omitted `to` is tomorrow so today is included; omitted `from` is 30 days before `to`; the maximum range is 366 days; `meta.to` is exclusive; re-running the seeder appends history. Demo accounts are placed in the heavy 10% so they can be used for timing. The seeder writes matching `trade_profit` ledger rows and updates balances in the same transaction, with the account rows locked.

The index is created `CONCURRENTLY` in its own migration, which must stay last so `migrate:rollback --step=1` can drop it for the before plan. If that concurrent build fails, PostgreSQL can leave an `INVALID` index and `IF NOT EXISTS` will skip the rebuild; drop `positions_closed_summary_idx` and migrate again. Rejected BRIN, partitioning, a daily rollup, and Redis caching of the summary; those notes are in `docs/performance.md`. After review I coalesced null `SUM(profit)` to `'0.0000'` and made invalid summary dates return 422 instead of throwing. Cursor drafted the endpoint, seeder, index and docs. I checked the feature tests, ran Larastan, seeded 1M rows, and compared the captured `EXPLAIN (ANALYZE, BUFFERS)` output.

# Task 5

Rebuilt the Appendix A3 widget as `<positions-table>`, a shadow-DOM custom element loaded as one static ES module. It reads `GET /api/accounts/{id}/positions` with `per_page=10` and walks every page, clones static `<template>` markup for the shell and rows, writes cell values with `textContent`, and subscribes to `private-accounts.{id}` over Reverb. Live events that arrive during a GET are buffered and replayed on the snapshot. After subscribe, the widget refetches once. If the socket drops, it polls every 5 seconds. Local demo host is `/portal`.

Assumptions: the demo page is local-only; `{account}` is the internal id; open positions have no floating profit, so the table shows symbol, side, volume, open price and comment; polling fallback is 5 seconds; the widget requests `per_page=10` and walks every page so the table can show every open position. That loop is there to save time: this slice has no paginator UI. Rejected a plain `mount()` module and React for this first slice; notes are in `docs/frontend-migration.md`. The PHP image has no Node, so the widget is not a Vite build and does not use laravel-echo. The demo page sets the Sanctum token as a property after login. Init writes Reverb keys before Composer boots artisan, because `BROADCAST_CONNECTION=reverb` needs them. `trades:simulate` is the wrong tool for watching `/portal`: it opens and closes trades on every demo login. `trades:open` and `trades:close` publish one Kafka event for a chosen account so the widget can show a new row or drop one. Cursor drafted the widget, Reverb wiring, tests and docs. I checked channel auth tests, ran Larastan, and exercised `/portal` in the browser: live open/close, hostile `comment` as text, polling after stopping Reverb, and reconnect.

# Additional change (task 2): Delay retry topics

Replaced the single `mt5.trade-events.retry` topic and its republish-to-tail busy loop with one delay topic per backoff step: `mt5.trade-events.retry.1` … `.4`. Each step has its own consumer (`trades:retry {step}`) that waits until `x-retry-at` and then applies. A later due message on a shorter delay is no longer held behind a longer backoff, and not-due copies are not circulated. `x-retry-at` now keeps milliseconds so the 200 ms waits are real.

The first delay-topic cut still parked a due retry on the same topic while the circuit was open, without incrementing `x-attempts`. With Postgres stopped, `retry-1` logged `unavailable` every few milliseconds and `mt5.trade-events.retry.1` grew past 4,000 records while `retry.2`–`.4` stayed near 50. Waiting out the cooldown and then trying Postgres fixed the park loop, but each failed Laravel connect still took about 4 seconds: DNS `timeout:1`, then the connector retry and the query reconnect. The 1 second cooldown had already expired when that connect returned, so every delay message paid the full timeout. Ingest skipped the database after the first failure, so `retry.1` filled immediately while `retry.2`–`.4` advanced at about one message every 5 seconds. `PostgresConnector` now makes one connect attempt, `PostgresConnection` does not retry a connection that never opened, and an open circuit advances a due retry without calling Postgres. The cooldown still probes the database about once a second.

Backoff uses `RetryPolicy::DELAY_MULTIPLIER` (5), so the waits are 200 ms, 1 s, 5 s and 25 s before jitter. Tests read that constant and the configured base delay instead of hardcoding 400 / 800 / 1600. `retry-4` uses `stop_grace_period: 45s` so a 25 s wait plus jitter can finish on shutdown.

Assumption: topic names use the step number, not the delay in milliseconds, so a change to `TRADE_LEDGER_RETRY_BASE_DELAY_MS` or the multiplier does not rename topics. Existing Kafka volumes still hold the old retry topic until `docker compose down -v`; `kafka-init` creates the new topics with `--if-not-exists`. Cursor drafted the routing, wait, Compose services, tests and docs. I checked the handler tests, Larastan, and that ingest still publishes attempt 1 to `retry.1`.

# What I would do with more time

The stretch goals are optional. Observability is partly there: ingest and retry write a JSON log line per event with `correlation_id`, Laravel serves `/up`, and Kafka UI on port 8081 shows consumer lag. With another day I would finish the rest of that list.

I would add a GitHub Actions workflow that runs `php artisan test` and Larastan on push and pull request. Tests and static analysis already run in the containers; CI would just make that automatic.

I would throttle the Sanctum account, positions and summary routes, not only `POST /api/login`, and add API security headers such as `X-Frame-Options`, `X-Content-Type-Options` and `Referrer-Policy`. Nginx already hides `X-Powered-By`.

I would make `/up` check Postgres, Redis and Kafka, and put the duplicate-payload warning on the same JSON ingestion channel as the per-event lines. Lag can stay in Kafka UI for this test.

I would also write the short note on MetaTrader 4 and Iress. The ledger, inbox and account lock can stay. What changes is the adapter: MT4 is order-ticket based, and Iress is typically FIX or a vendor API with fill events, so both would be mapped onto the current open/close/adjust model before they hit the processor.
