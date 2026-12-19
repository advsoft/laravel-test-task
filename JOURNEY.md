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
