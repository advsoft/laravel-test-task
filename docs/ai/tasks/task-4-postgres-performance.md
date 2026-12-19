# Task 4: PostgreSQL performance

Brief: `task.md` section 5, Task 4. Decision D7: `docs/ai/architecture.md`.

## Summary endpoint

Register this route here. Task 1 does not. The other-client 404 for it is part of the checklist below.

- `GET /api/accounts/{account}/summary?from=&to=` -> `Api\SummaryController` (invokable).
- `SummaryRequest`: `from` and `to` optional `date_format:Y-m-d`; default range is the last
  30 days; `to` must be after `from`; maximum range 366 days. Range is half-open
  `[from 00:00 UTC, to 00:00 UTC)`. Record these assumptions in `JOURNEY.md`.
- `GetAccountSummaryAction::handle(TradingAccount, CarbonImmutable $from, CarbonImmutable $to)`:

```sql
SELECT symbol,
       COUNT(*)    AS trade_count,
       SUM(volume) AS total_volume,
       SUM(profit) AS realised_profit
FROM positions
WHERE trading_account_id = ?
  AND status = 'closed'
  AND closed_at >= ?
  AND closed_at <  ?
GROUP BY symbol
ORDER BY symbol;
```

- `SymbolSummaryResource`: `trade_count` int, `total_volume` and `realised_profit` strings;
  `meta.from` and `meta.to` echo the effective range.

## Data volume

- `positions:seed-history --rows=1000000 --accounts=5000 --symbols=30 --months=24`:
  - creates the missing accounts (owned by a dedicated `perf@example.com` user, plus the demo
    users' accounts) with logins from `6000000`;
  - inserts positions with one `INSERT ... SELECT ... FROM generate_series(1, :chunk)` per chunk
    of 100k rows, not Eloquent factories;
  - skewed distribution: about 10% of accounts get about 50% of trades; symbols weighted
    (EURUSD and XAUUSD most common); `closed_at` spread over the last 24 months;
  - inserts matching `ledger_entries` (`trade_profit`) in SQL and recomputes balances, so
    `ledger:verify` still passes;
  - finishes with `VACUUM (ANALYZE) positions, ledger_entries`.
  - Runtime target: under 2 minutes in Docker.

## Index (separate migration)

```sql
CREATE INDEX positions_closed_summary_idx ON positions (trading_account_id, closed_at)
  INCLUDE (symbol, volume, profit)
  WHERE status = 'closed';
```

## Measuring

- `perf:explain-summary {account} {from} {to}` prints
  `EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT)` for the exact query the action runs (shared SQL).
- Procedure for `docs/performance.md`:
  1. `migrate:rollback --step=1` (drop the index), `VACUUM ANALYZE positions`.
  2. Run the explain command for a heavy account and a typical account, 1-month and 12-month
     ranges; keep the warm-cache run.
  3. `migrate` (add the index), `VACUUM ANALYZE positions`, repeat.
  4. Optionally time the HTTP endpoint (`curl -w '%{time_total}'`) before and after.

## `docs/performance.md` contents

- The query, the relevant schema and the index definition.
- Before and after `EXPLAIN (ANALYZE, BUFFERS)` output with timings and buffer counts.
- What changed: sequential or bitmap heap scan over many pages vs Index Only Scan on a small
  partial index; why `INCLUDE` avoids heap fetches; why the visibility map (VACUUM) matters;
  why the partial predicate keeps open positions out of the index.
- Rejected or deferred alternatives: BRIN on `closed_at` (no per-account filter), monthly
  range partitioning (worth it around 100M rows or for retention), a daily
  `account_symbol_daily_stats` rollup (fast for long ranges but needs maintenance and only
  day granularity), caching the response in Redis (closed history is immutable, so this is
  safe for past ranges).

The index migration `2026_12_19_000005_add_positions_closed_summary_index` must stay the
latest migration so `migrate:rollback --step=1` drops only that index. The migration
uses `CREATE INDEX CONCURRENTLY IF NOT EXISTS`. If that build fails, PostgreSQL can keep
an `INVALID` index of the same name; drop it with `DROP INDEX CONCURRENTLY IF EXISTS
positions_closed_summary_idx` and migrate again.

## Acceptance checklist

- [x] Endpoint returns correct per-symbol aggregates as strings (test with known fixtures).
- [x] Boundaries: a position closed exactly at `to` is excluded, at `from` included (test).
- [x] Open positions are never counted (test).
- [x] Other client's account returns 404; invalid dates return 422 in the error envelope (test).
- [x] Seeder loads 1,000,000+ closed positions; `ledger:verify` passes afterwards.
- [x] Before and after plans captured; after uses Index Only Scan with `Heap Fetches: 0` or near 0.
- [x] `docs/performance.md` written; JOURNEY updated with the indexing decision.
