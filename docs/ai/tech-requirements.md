# Technical requirements

Source: `task.md` (Rostro Group, Senior Full-Stack Laravel Developer test, v1.0).
This file restates the hard requirements and adds the project decisions taken on top of them.

## Stack

| Concern | Required by brief | Chosen |
| --- | --- | --- |
| Language / framework | PHP 8.5, Laravel 13 | `php:8.5-fpm` image, Laravel 13 |
| HTTP server | not specified | nginx (`nginx:alpine`) in front of php-fpm |
| Database | PostgreSQL 15+ | `postgres:17-alpine` |
| Cache, queues, locks | Redis or Valkey | official Redis (`redis:8-alpine`) with the phpredis driver |
| Messaging | Kafka or Redpanda | official Apache Kafka (`apache/kafka:4.x`), one broker, plus `kafbat/kafka-ui` |
| Kafka client | any maintained PHP client | `mateusjunges/laravel-kafka` |
| Auth | Laravel Sanctum | Sanctum personal access tokens |
| API docs | not specified | `dedoc/scramble`; OpenAPI in `docs/openapi.json` |
| Static analysis | stretch goal | Larastan level 8 |
| WebSockets (Task 5) | Laravel Reverb or similar | Reverb, added in Task 5; until then `BROADCAST_CONNECTION=log` |
| Positions widget (Task 5) | vanilla JS (module or web component); React if explained | custom element `<positions-table>` |

Version risks to check while scaffolding: the `rdkafka` extension must build on PHP 8.5,
and `mateusjunges/laravel-kafka` must support Laravel 13.

## Non-functional requirements

- **One command start:** `docker compose up` starts app, nginx, PostgreSQL, Redis, Kafka,
  topic creation, two ingest consumers, one retry consumer and a queue worker from a fresh clone.
- **Tests:** `docker compose exec app php artisan test` runs the full suite against the
  PostgreSQL database `trade_ledger_test`.
- **Exact money:** money and prices are `NUMERIC` in the database and strings in JSON and
  Kafka payloads; never floats. In PHP use `BcMath\Number` or SQL arithmetic.
- **Security:** clients only ever see their own accounts; all input is validated; the
  `comment` field is untrusted; no secrets committed (`src/.env.example` only).
- **Reliability:** event ingestion is idempotent (`events_inbox` in the same transaction,
  with the domain unique keys as a backstop), correct with at least two concurrent
  consumers, tolerant of out-of-order events. Transient failures are handed to
  `mt5.trade-events.retry` (max 5 attempts, exponential backoff) without blocking the
  ingest partitions. Poison messages are dead-lettered immediately.
- **Performance:** the summary endpoint stays fast with at least 1 million closed positions.

## Column precision (project decision)

| Kind | PostgreSQL type | Example |
| --- | --- | --- |
| Money (balance, profit, ledger amount) | `numeric(20,4)` | `"1250.5000"` |
| Price (open, close, bid, ask) | `numeric(20,8)` | `"1.08432000"` |
| Volume in lots | `numeric(12,2)` | `"1.50"` |
| MT5 login, position ticket | `bigint` | `5012345` |
| Event id | `uuid` | `8f14e45f-...` |

## Repository and submission requirements

- Public GitHub repository, history built from small focused commits (no final squash).
  Feature branches and PRs into `main` are welcome.
- `README.md`: how to start the stack, run tests, run the simulator and log in with seeded
  credentials.
- `JOURNEY.md`: timeline, plan and estimates vs actual, decisions and trade-offs, problems,
  assumptions, what is unfinished, AI usage and how its output was checked.
- Documents per task: `docs/performance.md` (Task 4), `docs/frontend-migration.md` (Task 5),
  `docs/code-review.md` (Task 6, done).

## Definition of done (per task)

- [ ] `docker compose up` works from a clean clone (`docker compose down -v` first).
- [ ] `php artisan test` passes; Larastan is clean.
- [ ] Acceptance checklist in `docs/ai/tasks/<task>.md` is fully ticked or the gaps are
      listed in `JOURNEY.md` under "What is unfinished".
- [ ] `README.md` and `JOURNEY.md` updated.
- [ ] Work committed in small commits and merged into `main`.
