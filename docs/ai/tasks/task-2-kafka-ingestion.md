# Task 2: Resilient Kafka ingestion

Brief: `task.md` section 5, Task 2. Event schema and state machine:
`docs/ai/trade-ledger-spec.md`. Decisions D1 to D6: `docs/ai/architecture.md`.

## Schema (this task's migration)

`events_inbox` is created here, not in Task 1. The Task 1 unique keys are the backstop
and must already exist: `ledger_entries.event_id`, and `(trading_account_id, position_id)`.

- `events_inbox`: `event_id uuid primary key`, `event_type varchar(32) not null`,
  `login bigint not null`, `payload_sha256 char(64) not null`, `outcome varchar(32) not null`
  (`InboxOutcome`: `applied`, `merged`, `noop`), `processed_at timestamptz not null`.
  No `updated_at`.
- Model `EventInbox`, with a factory. `payload_sha256` is the SHA-256 of the raw message body.

## Components (`src/app/Ingestion/`)

- `TradeEventPayload` (`final readonly`): `fromJson(string $raw): self` validates against the
  spec and throws `MalformedEventException` with a `DlqReason`. Amounts stay strings.
- `TradeEventProcessor::process(TradeEventPayload $event): ProcessingOutcome`:
  1. `DB::transaction(...)`
  2. `INSERT INTO events_inbox ... ON CONFLICT (event_id) DO NOTHING`. Zero rows means
     `ProcessingOutcome::Duplicate`: read the stored `payload_sha256`, log a warning when
     it differs, and return without business writes. On a new row, insert `outcome` as
     `applied` because the column is not null, then overwrite it with the real outcome
     before commit. The placeholder is never visible outside this transaction.
  3. `TradingAccount::where('login', ...)->lockForUpdate()->first()`; missing means
     `UnknownAccountException` (poison, transaction rolls back, so no inbox row remains).
     Currency mismatch is also poison.
  4. Dispatch on `EventType`. Position writes are conditional, so a repeat cannot reopen
     or double-close:
     - opened: insert the position, or on conflict fill `open_price`, `opened_at`,
       `open_event_id` only where those are null. Outcome `merged` when filling a closed
       row, `applied` when creating one. Never touch the balance.
     - closed: `UPDATE ... WHERE close_event_id IS NULL` (set `close_price`, `profit`,
       `closed_at`, `status`, `close_event_id`); if no row exists, insert it closed with
       open fields null. Credit only when that update or insert actually wrote the close.
       A close for an already-closed position (including one with a different `event_id`)
       writes nothing and is outcome `noop`.
     - adjusted: credit `profit` (the amount). Outcome `applied`.
  5. Credit only after the close write succeeded, or for `balance.adjusted`. Under the
     account lock, compute `balance_after` from the locked balance with `BcMath\Number`,
     insert `ledger_entries` with `ON CONFLICT (event_id) DO NOTHING`, then
     `UPDATE trading_accounts SET balance = balance + ?` only when that insert writes a
     row. A conflicting ledger row changes nothing: set the inbox outcome to `noop` and
     still commit, so this `event_id` is recorded and will not be retried.
  6. `PositionUpdated::dispatch(...)` (after commit) for position events that were
     `applied` or `merged`. Not for `noop` or duplicates.
- `RetryPolicy`: `isTransient(Throwable): bool` (SQLSTATE `08*`, `40P01`, `40001`, `55P03`,
  Redis connection errors), `delayMs(int $attempt): int` (200 ms base, `DELAY_MULTIPLIER` 5,
  +-20% jitter), `maxAttempts = 5` from config. Five calls of the processor, then the DLQ.
  The waits between them are 200 ms, 1 s, 5 s and 25 s. The ingest loop does not sleep. A delay
  consumer waits until `x-retry-at` on its own topic.
- `PublishesRetries` / `RetryPublisher::publish(Message $original, int $attempts, DateTimeInterface $retryAt)`:
  same key and body, topic `config('trade_ledger.topics.retry.{attempts}')`. Header names are constants
  on `KafkaHeaders`: `x-attempts`, `x-retry-at` (UTC with milliseconds), `x-original-topic`,
  `x-original-partition`, `x-original-offset`, `x-correlation-id`. `RetryPublisher` is
  `final` and bound to `PublishesRetries`.
- `DeadLetterPublisher::publish(Message $original, DlqReason $reason, Throwable $e, int $attempts)`:
  same key and body as the original, headers `x-dlq-reason`, `x-error-class`,
  `x-error-message` (truncated to 500 chars), `x-attempts`, `x-original-topic`,
  `x-original-partition`, `x-original-offset`, `x-correlation-id`.
- `DlqReason` enum: `invalid_json`, `schema_violation`, `unknown_event_type`, `unknown_account`,
  `currency_mismatch`, `retries_exhausted`, `processing_error`. The last value is for
  non-transient errors that are not validation failures (a bug or a constraint violation).
  Those go to the DLQ immediately, leave no inbox row, and can be replayed after a fix.
- `PositionUpdated` event: `ShouldBroadcast`, `ShouldDispatchAfterCommit`,
  `broadcastAs('position.updated')`, private channel `accounts.{id}`, payload built from
  `PositionResource`. Channel auth in `routes/channels.php`. The browser client is Task 5.

## Commands

- `trades:consume`: laravel-kafka consumer on `config('trade_ledger.topics.events')`, group
  `config('trade_ledger.consumer_group')` (`trade-ledger`), manual commit, SIGTERM-aware
  (finish the current message, commit, exit). Per message: parse, call the processor once.
  Poison goes to the DLQ. A transient error is published to `mt5.trade-events.retry.1` with
  `x-attempts = 1`, and the offset is committed only after that publish succeeds. Structured
  log line per message with `correlation_id` = `event_id` (or a generated id when unparsable),
  partition, offset, outcome.
- `trades:retry {step}`: same image, one replica per delay step, group
  `config('trade_ledger.retry_consumer_groups.{step}')` (`trade-ledger-retry-1` … `-4`), on
  `config('trade_ledger.topics.retry.{step}')`. If `x-retry-at` is in the future, wait until
  then. Then call the processor. Success commits. A transient error with attempts still
  remaining publishes the next attempt (`x-attempts + 1`, a new `x-retry-at`) to the next
  delay topic. The fifth failure goes to the DLQ with `retries_exhausted`. Poison on a delay
  topic also goes straight to the DLQ. While the circuit is open, a due retry does not call
  the processor: it counts as a failed attempt and moves to the next delay topic, so a down
  database cannot stall `retry.1` at one slow connect per message.
- `trades:simulate --count=500 --duplicate-rate=0.05 --reorder-rate=0.05 --malformed-rate=0.02 --seed=`:
  uses seeded logins, symbols with realistic prices (EURUSD ~1.08, GBPUSD ~1.27, USDJPY ~150,
  XAUUSD ~2650, US500 ~6000...), random-walk prices, volumes 0.01-5.00, lifecycles of
  open then close plus occasional `balance.adjusted`. Profit computed with BCMath from the
  price difference times volume times contract size. Injects duplicates (re-sends the same
  payload), reorders (close sent before open) and malformed messages (bad JSON, missing
  `event_id`, float `price`, unknown `event_type`, unknown login). Prints a summary.
  `--seed` reproduces keys and bodies, including `event_id`, position tickets and
  `occurred_at`.
- `ledger:verify`: for every account compares `balance` with `SUM(ledger_entries.amount)`;
  reports mismatches; exit code 1 on any mismatch.

## Acceptance checklist

- [x] Same event processed twice: balance, positions, ledger and `events_inbox` row count
      unchanged; no second `PositionUpdated` (test).
- [x] Same `event_id` with a different body: still skipped, and a warning is logged (test).
- [x] A second `position.closed` with a different `event_id` does not credit profit again
      and does not change the position (test).
- [x] Close before open: final position row and balance equal to the in-order result (test).
- [x] `balance.adjusted` credits and debits with an exact decimal string result (test).
- [x] Malformed payloads of each kind map to the right `DlqReason` (unit test).
- [x] `RetryPolicy` classifies transient vs permanent errors and grows the delay by `DELAY_MULTIPLIER` (unit test).
- [x] A transient failure on the main consumer publishes to the first delay topic and commits only
      after that publish (`Kafka::fake()` test). The ingest loop does not sleep.
- [x] A retry message that is not due yet waits until `x-retry-at`, then applies, and is not republished (test).
- [x] An open circuit advances a due retry to the next delay topic without calling the processor (test).
- [x] The fifth failed attempt is published to the DLQ with `retries_exhausted` (test).
- [x] DLQ message carries the original key, body and reason headers (`Kafka::fake()` test).
- [x] `PositionUpdated` dispatched only for `applied` and `merged` position events, not for
      `noop` or duplicates (test).
- [x] Manual run: `trades:simulate --count=500` with 2 consumers, then `ledger:verify` passes,
      kafka-ui shows the malformed messages in the DLQ and consumer lag drains to 0.
- [x] Manual run: `docker compose stop postgres` during a simulation, restart before the
      fifth failed attempt: events are applied from the delay topics and ingest lag stays
      drained. The backoff waits add up to about 31 seconds before jitter. Leave Postgres down through
      all 5 attempts: they land in the DLQ with `retries_exhausted`, and `retry.2`–`.4`
      fill at the delay-consumer pace rather than waiting on a connect timeout per message.
- [x] JOURNEY: locking choice, idempotency (inbox plus domain backstop), ordering approach,
      retry design, assumptions (unknown login is poison, currency must match the account).
