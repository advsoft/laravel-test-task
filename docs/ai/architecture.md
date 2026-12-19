# Trade Ledger: architecture and decisions

## Components

```mermaid
flowchart LR
  Sim["trades:simulate"] -->|"key=login"| Topic["mt5.trade-events (6 partitions)"]
  Topic --> C1[consumer_1]
  Topic --> C2[consumer_2]
  C1 --> Proc[TradeEventProcessor]
  C2 --> Proc
  Proc -->|"transient"| Retry["mt5.trade-events.retry"]
  Retry --> RC[retry consumer]
  RC --> Proc
  Proc -->|"tx + FOR UPDATE"| PG[(PostgreSQL)]
  Proc -->|"poison or 5 failed attempts"| DLQ["mt5.trade-events.dlq"]
  Proc -->|"afterCommit"| Q[(Redis queue)]
  Q --> Worker[queue worker] --> Reverb[Reverb]
  Reverb --> Browser[positions-table]
  Client --> Nginx[nginx] --> FPM[php-fpm app] --> PG
  Browser -->|"Bearer token"| FPM
```

## Docker services

| Service | Image | Role |
| --- | --- | --- |
| `init` | app image | one-shot: `.env`, `composer install`, app key, Reverb keys, `migrate`, `db:seed` |
| `app` | app image | php-fpm serving the API |
| `web` | `nginx:alpine` | HTTP on `localhost:8080`, proxies PHP to `app:9000` |
| `consumer` | app image | `php artisan trades:consume`, `deploy.replicas: 2` |
| `retry` | app image | `php artisan trades:retry`, one replica, same processor |
| `queue` | app image | `php artisan queue:work redis` (broadcasts) |
| `reverb` | app image | `php artisan reverb:start`, host port `8082` |
| `postgres` | `postgres:17-alpine` | primary DB plus `trade_ledger_test`, tuned config. Host port `54320` is published on purpose for local development. This machine already uses `5432` |
| `redis` | `redis:8-alpine` | quote cache, broadcast queue, quote-fill lock |
| `kafka` | `apache/kafka:4.1.1` | one Apache Kafka broker, `kafka:9092` on the Compose network, not published to the host. Broker logs persist on the `kafkadata` volume |
| `kafka-init` | `apache/kafka:4.1.1` | one-shot: creates `mt5.trade-events` (6 partitions), `mt5.trade-events.retry` (6) and the DLQ (3) |
| `kafka-ui` | `kafbat/kafka-ui` | `localhost:8081`, topics, DLQ messages, consumer lag |

Startup order: `postgres`, `redis`, `kafka` healthy, then `kafka-init` and `init` complete,
then `app`, `web`, `consumer`, `retry`, `reverb`, `queue`. PHP publishes to Reverb at
`reverb:8080`. The browser connects to `localhost:8082`.

`mt5.trade-events` has 6 partitions. The stack starts with 2 ingest consumers, so each
owns 3. The same group can grow to 6 consumers, one partition each. A 7th member sits
idle, because a partition is assigned to only one consumer in the group. The retry topic
has the same 6 partitions, so a login key lands on the same partition number, and that
group can also grow to 6. The DLQ has 3 partitions. Nothing in the app consumes it, so it
does not need the ingest split. One partition would put every dead letter in a single log.

## Directory layout

The Laravel application lives in `src/`. Compose, `docker/`, `docs/`, and the brief stay at the repo root.

```
src/
  app/
    Actions/            GetAccountSummaryAction, SymbolSummary, ...
    Casts/              DecimalString
    Console/Commands/   ConsumeTradeEvents, ConsumeTradeRetries, SimulateTrades, OpenDemoTrade, CloseDemoTrade, VerifyLedger, SeedPositionHistory, ExplainSummary, FetchQuotes
    Enums/              EventType, PositionSide, PositionStatus, LedgerEntryType, InboxOutcome, ApiErrorCode, DlqReason, ProcessingOutcome, PricingFailureReason, CachedQuoteState, QuoteSource
    Events/             PositionUpdated
    Exceptions/         ApiExceptionRenderer, LedgerEntryImmutableException, PoisonMessageException, MalformedEventException, UnknownAccountException, CurrencyMismatchException, PricingUnavailableException
    Support/            TradeLedgerConfig, ApiErrorOpenApi, NumericString, DecimalPattern
    Database/           QuotedEnumValues, PostgresConnector
    Pricing/            PricingClient, SoapPricingClient, CachedPricingClient, Quote, QuoteLookup, PricingXml, RequestedSymbols
    Http/Controllers/   FakeLegacyPricingController, PortalController
    Http/Controllers/Api/
    Http/Middleware/    EnsureLocalEnvironment
    Http/Requests/      LoginRequest, ListPositionsRequest, SummaryRequest
    Http/Resources/     TradingAccountResource, PositionResource, SymbolSummaryResource
    Ingestion/          TradeEventPayload, AppliesTradeEvents, TradeEventProcessor, RetryPolicy, PublishesRetries, RetryPublisher, DeadLetterPublisher, KafkaHeaders, RawBodyDeserializer, IngestMessageHandler, RetryMessageHandler, DatabaseCircuitBreaker
    Performance/        PositionHistorySeeder, HistorySymbols, HistorySymbol
    Simulation/         TradeSimulator, TradeEventPublisher, DemoTradeTarget, SymbolCatalog, SymbolSpec
    Models/             User, TradingAccount, Position, LedgerEntry, EventInbox
    Policies/           TradingAccountPolicy
  config/trade_ledger.php   topics, consumer groups, retry settings, pricing cache, widget
  config/scramble.php       OpenAPI title, local docs UI, bearer security
  resources/fixtures/pricing/   Appendix A2 SOAP fixtures
  public/js/positions-table.js   Task 5 web component
docker/                   php, nginx, postgres
```

## Key decisions

### D1. Concurrency: DB transaction plus row lock, not a Redis lock

Each event is applied in one transaction: insert into `events_inbox`, lock the
account with `SELECT ... FOR UPDATE`, change the position, and, only when a ledger row
was actually inserted, update the balance with `balance = balance + ?`. Then commit.

- The lock lives next to the data and is released exactly at commit or rollback.
- A Redis lock has a lease that can expire during a GC pause or a slow query, after which two
  writers proceed; it also adds a second system that must agree with the DB.
- Kafka key partitioning already routes one login to one consumer; the row lock covers
  rebalances, redeliveries and other writers (for example future API withdrawals).
- Rejected: optimistic locking with a version column (retry storms on hot accounts),
  `SERIALIZABLE` isolation (more aborts, harder to reason about).

### D2. Idempotency: inbox table, with domain constraints as a backstop

Primary guard is `events_inbox`, created in Task 2 (not with the domain tables). In the
same transaction as the business writes: `INSERT INTO events_inbox (event_id, payload_sha256, ...)
ON CONFLICT DO NOTHING`. Zero affected rows means this `event_id` was already processed:
if the stored hash differs, log a warning (the bridge reused an id); either way, commit
no business writes. The inbox row and the effect commit together, so at-least-once Kafka
delivery has an exactly-once effect. A dead-lettered event never inserts a row, because
that transaction does not commit, so a DLQ replay can still be applied.

The domain constraints are the backstop. They already exist for the ledger invariants, and
the processor uses them so a skipped inbox check, or two different `event_id`s for the same
close, still cannot double-credit:

- `ledger_entries.event_id` is unique. Insert the ledger row with `ON CONFLICT DO NOTHING`
  and change the balance only when that insert writes a row.
- `positions (trading_account_id, position_id)` is unique.
- A close sets `close_event_id` only while it is null, and credits profit only when that
  write actually closes the position.
- An open fills `open_price`, `opened_at` and `open_event_id` only while they are null,
  and never changes the balance.

Rejected: deduplicating with a Redis `SET NX` (it cannot commit with Postgres). Rejected:
Kafka exactly-once transactions (they do not cover the database writes, and a bridge
re-send is a new message). Rejected: storing the consumed offset instead of `event_id`
(a re-send arrives at a new offset). Rejected: domain constraints alone (each event type
grows its own idempotency logic, and a duplicate open has no ledger row to collide on).
Rows are kept for this test; in production, prune past Kafka retention plus a margin for
how long the bridge may keep re-sending.

### D3. Ordering: commutative merge per position

A `position.closed` that arrives first creates the position as closed and credits the
profit immediately (the close event carries the realised profit). A later
`position.opened` only fills `open_price` and `opened_at`. See the state machine in
`trade-ledger-spec.md`.

- Rejected: parking early closes in a pending table (delays the balance and needs a sweeper).
- Rejected: pausing the partition until the open arrives (can block it forever).

### D4. Retries: one retry topic, applied by its own consumer

A transient error (SQLSTATE `08*` connection, `40P01` deadlock, `40001` serialization,
`55P03` lock timeout, Redis connection errors) is not retried in the ingest loop. The main
consumer publishes the same key and body to `mt5.trade-events.retry` and commits only after
that publish succeeds. Headers (`KafkaHeaders`): `x-attempts` (failures so far), `x-retry-at`
(ISO-8601 UTC), plus the original topic, partition, offset and correlation id. The next
delay doubles from 200 ms (200, 400, 800, 1.6 s, ±20% jitter). The fifth failed attempt is
published to the DLQ with `retries_exhausted`.

`trades:retry` is one replica of the same image and runs `TradeEventProcessor`. A message
whose `x-retry-at` is still in the future is published back to the tail of the retry topic
and the offset is committed, so the loop never sleeps. A due message is applied. Another
transient failure publishes the next attempt; success commits and finishes. The inbox and
the account row lock make this second apply safe.

The live partitions see each event once, so an outage cannot pile copies in front of new
trades, and `mt5.trade-events` lag still means "not yet attempted." Recovery load sits on a
consumer that can be scaled on its own.

When Postgres is unreachable, each connect used to take about 32 seconds: Docker DNS waited
8 seconds for the stopped `postgres` name, and Laravel retried that four times. PHP
containers now use DNS `timeout:1` and `attempts:1`, the pgsql DSN sets `connect_timeout`,
and a circuit breaker skips the database for one second after a connection failure. Later
ingest messages go to the retry topic immediately. While that circuit is open, a due retry
is republished without incrementing `x-attempts`. After the one-second cooldown the retry
consumer tries Postgres again. If the database is still down, `x-attempts` increases and
the circuit opens for another second. A long outage still spends the five attempts and
lands in the DLQ with `retries_exhausted`.

Known limitation, left as-is for now: the retry topic is Kafka offset order, not
`x-retry-at` order. While a message is not due, the retry consumer republishes it to the
tail and immediately reads the next offset. A later due message on the same partition is
applied without waiting for the earlier backoff. The cost is a busy loop: each not-due
message is copied again as soon as it is read, so the retry topic fills with deferred
copies and the consumer spends CPU and Kafka I/O circulating them until `x-retry-at`.

The correct fix is one delay topic per backoff step (200 ms, 400 ms, 800 ms, 1.6 s), each
with its own consumer. A message then waits on the topic that matches its delay, a later
due message on a shorter-delay topic is not held behind a longer backoff, and the retry
path does not need to republish not-due copies. Sleeping on the current single retry
topic until `x-retry-at` would stop the busy loop and would also block a later due
message behind an earlier one that is still waiting.

- Rejected: sleeping in the main consume loop (blocks every partition that instance owns).
- Rejected: a router that puts the message back on `mt5.trade-events` (retries sit in front
  of new events, and the topic fills with up to five copies).
- Rejected: sleeping on the retry consumer until `x-retry-at` (head-of-line blocking: a
  later due message waits for an earlier not-due message on the same partition).
- Deferred: one delay topic per backoff step. This is the intended fix for the busy loop
  above; Task 2 keeps the single retry topic and republish-to-tail.

### D5. Poison messages and offsets

Malformed JSON, schema violations, float-typed amounts and unknown logins are dead-lettered
immediately with headers `x-dlq-reason` (`DlqReason` enum), `x-error-class`, `x-attempts`,
`x-original-topic`, `x-original-partition`, `x-original-offset`, `x-correlation-id`.
They never enter the retry topic. Offsets are committed manually only after the message is
applied, published to the retry topic, or dead-lettered.

### D6. Broadcasting after commit

`PositionUpdated` implements `ShouldBroadcast` and `ShouldDispatchAfterCommit`, so clients are
never told about data that was rolled back, and the consumer is not slowed by the socket.
The queue worker publishes to Reverb. `<positions-table>` subscribes to `private-accounts.{id}`
with a Sanctum bearer token. If the socket drops, the widget polls
`GET /api/accounts/{id}/positions` every 5 seconds until the socket is healthy again.

### D7. Summary performance: partial covering index

```sql
CREATE INDEX positions_closed_summary_idx ON positions (trading_account_id, closed_at)
  INCLUDE (symbol, volume, profit) WHERE status = 'closed';
```

Gives an Index Only Scan for the summary query. Added in its own migration so the "before"
plan can be reproduced with `migrate:rollback --step=1`. Alternatives (BRIN, partitioning,
daily rollups) are discussed in `docs/performance.md`.

### D8. Cross-tenant access returns 404

`TradingAccountPolicy` uses `Response::denyAsNotFound()` so account ids cannot be enumerated.

### D9. Quote cache: Redis TTL plus a per-symbol lock

`GetQuotes` results are cached per symbol for 5 seconds as plain arrays, not `Quote`
objects (`serializable_classes` is false). A miss takes a fill lock for each missing
symbol, in sorted order, re-reads the cache, and only then calls SOAP once for the
symbols that are still missing. Waiters block on the lock instead of calling the legacy
service. Lock TTL and lock wait are separate settings; both are longer than the HTTP
connect and request timeouts combined. The lock is a short lease around a cache fill.
It is not the balance lock from D1: the worst outcome of an expired lease is a second
SOAP call, not a double credit. If the lock cannot be acquired, or Redis is down, throw
`PricingUnavailableException` rather than calling SOAP anyway.

The SOAP call uses the HTTP client and the Appendix A2 fixtures. `ext-soap` is not
installed, and there is no WSDL. Timeouts and connection failures are separate
`PricingFailureReason` values. A fake endpoint serves the success fixture only when
`APP_ENV` is `local`, so `pricing:quotes` can be run against the stack. SOAP Faults
are covered by tests. The command prints a `source` column (`cache` or `soap`) for
debugging and testing.

### D10. Positions widget: a custom element

`<positions-table>` is a custom element with a shadow DOM, loaded as one ES module from
`public/js/positions-table.js`. Connecting the tag fetches and subscribes; removing it
closes the socket and stops the poll. The jQuery page only places the tag. The demo host
is local-only `GET /portal`. The module talks to Reverb with the Pusher protocol; the PHP
image has no Node, so the widget is not built with Vite. The widget requests
`per_page=10` and walks every page so the table can show every open position. That loop
is there to save time: this slice has no paginator UI.

Placing the tag is the easy piece of replacing this widget. The old page stays up, one
tag takes the place of one table, and no second framework is added. The hard piece is
unchanged: the widget still needs a Sanctum token and the internal account id instead
of `positions.php?login=`. The shadow DOM keeps the old `#positions` styles and
scripts off the new table while both are on the page. The cost is that the portal's CSS
does not apply inside the element, so the widget carries its own styles until a design
system exists. The shell and rows are cloned from static `<template>` markup.
`textContent` keeps `comment` as text; the shadow tree does not.

The stable boundary is the tag and its attributes, plus the REST payload and
`position.updated`. A later React tree can mount inside the same element without
changing the jQuery page. Replacing the tag itself with a React root is a page edit.
Once many widgets must share session state or one design system, a custom element per
widget stops being the obvious choice. That is a later decision.

- Rejected: a plain module with `mount()` (the host must start and stop it, and the
  table shares the page DOM).
- Rejected: React now (a second runtime inside the jQuery portal).
