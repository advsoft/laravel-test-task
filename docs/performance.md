# Summary query performance

Measured on 19 Dec 2026 in Docker (`postgres:17-alpine`, `shared_buffers = 256MB`) after
`positions:seed-history --rows=1000000 --accounts=5000 --symbols=30 --months=24 --seed=42`.
The table then held 1,000,222 positions (1,000,221 closed) across 5,000 accounts.
`ledger:verify` passed. The seed finished in 58 seconds.

The plans below are warm-cache `EXPLAIN (ANALYZE, BUFFERS)` from
`perf:explain-summary`, which runs the same SQL as `GetAccountSummaryAction`.
The captured plans used `SUM(volume)` and `SUM(profit)` without `COALESCE`.
The current query wraps those sums so a null profit still returns a decimal string;
that does not change the index scan.

- Heavy account: `trading_accounts.id = 1` (demo login `5012345`, 1,110 closed positions).
- Typical account: `trading_accounts.id = 1009` (login `6001000`, 103 closed positions).
- 1-month range: `from=2026-11-19`, `to=2026-12-19`.
- 12-month range: `from=2025-12-19`, `to=2026-12-19`.

HTTP timings were not recorded. The query plans are the evidence for this task.

## Query

```sql
SELECT symbol,
       COUNT(*)                                         AS trade_count,
       COALESCE(SUM(volume), 0)::numeric(12, 2)         AS total_volume,
       COALESCE(SUM(profit), 0)::numeric(20, 4)         AS realised_profit
FROM positions
WHERE trading_account_id = ?
  AND status = 'closed'
  AND closed_at >= ?
  AND closed_at <  ?
GROUP BY symbol
ORDER BY symbol;
```

The range is half-open: `[from 00:00 UTC, to 00:00 UTC)`.

## Schema

`positions` stores one row per MT5 ticket per account. Money and volume are `NUMERIC`.
`closed_at` is `timestamp with time zone`.

Relevant indexes before this task:

- `positions_trading_account_id_index` on `(trading_account_id)`
- `positions_open_symbol_idx` on `(trading_account_id, symbol) WHERE status = 'open'`
- unique `(trading_account_id, position_id)`

The summary index, added in its own migration so `migrate:rollback --step=1` can drop it:

```sql
CREATE INDEX positions_closed_summary_idx ON positions (trading_account_id, closed_at)
  INCLUDE (symbol, volume, profit)
  WHERE status = 'closed';
```

The migration builds it with `CREATE INDEX CONCURRENTLY`. After the seed the heap was
166 MB and this index was 56 MB.

If a concurrent build fails, PostgreSQL can leave `positions_closed_summary_idx` in
place as `INVALID`. The next `migrate` then hits `IF NOT EXISTS` and skips the rebuild.
Drop that index and run `migrate` again:

```sql
DROP INDEX CONCURRENTLY IF EXISTS positions_closed_summary_idx;
```

## Before the index

PostgreSQL used the existing account btree, then filtered `status` and `closed_at` on
the heap. Every matching account row was fetched, including closed trades outside the
date range.

### Heavy account, 1 month

```
GroupAggregate  (cost=683.48..683.68 rows=7 width=78) (actual time=0.925..0.936 rows=17 loops=1)
  Group Key: symbol
  Buffers: shared hit=1061
  ->  Sort  (cost=683.48..683.50 rows=8 width=18) (actual time=0.920..0.921 rows=32 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 26kB
        Buffers: shared hit=1061
        ->  Bitmap Heap Scan on positions  (cost=5.78..683.36 rows=8 width=18) (actual time=0.255..0.903 rows=32 loops=1)
              Recheck Cond: (trading_account_id = '1'::bigint)
              Filter: ((closed_at >= '2026-11-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone) AND ((status)::text = 'closed'::text))
              Rows Removed by Filter: 1078
              Heap Blocks: exact=1058
              Buffers: shared hit=1061
              ->  Bitmap Index Scan on positions_trading_account_id_index  (cost=0.00..5.78 rows=181 width=0) (actual time=0.147..0.147 rows=1110 loops=1)
                    Index Cond: (trading_account_id = '1'::bigint)
                    Buffers: shared hit=3
Planning Time: 0.076 ms
Execution Time: 0.984 ms
```

### Heavy account, 12 months

```
GroupAggregate  (cost=686.30..687.86 rows=29 width=78) (actual time=1.107..1.206 rows=30 loops=1)
  Group Key: symbol
  Buffers: shared hit=1061
  ->  Sort  (cost=686.30..686.53 rows=90 width=18) (actual time=1.100..1.116 rows=569 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 47kB
        Buffers: shared hit=1061
        ->  Bitmap Heap Scan on positions  (cost=5.80..683.38 rows=90 width=18) (actual time=0.229..0.984 rows=569 loops=1)
              Recheck Cond: (trading_account_id = '1'::bigint)
              Filter: ((closed_at >= '2025-12-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone) AND ((status)::text = 'closed'::text))
              Rows Removed by Filter: 541
              Heap Blocks: exact=1058
              Buffers: shared hit=1061
              ->  Bitmap Index Scan on positions_trading_account_id_index  (cost=0.00..5.78 rows=181 width=0) (actual time=0.145..0.145 rows=1110 loops=1)
                    Index Cond: (trading_account_id = '1'::bigint)
                    Buffers: shared hit=3
Planning Time: 0.080 ms
Execution Time: 1.259 ms
```

### Typical account, 1 month

```
GroupAggregate  (cost=683.48..683.68 rows=7 width=78) (actual time=0.116..0.119 rows=5 loops=1)
  Group Key: symbol
  Buffers: shared hit=105
  ->  Sort  (cost=683.48..683.50 rows=8 width=18) (actual time=0.111..0.112 rows=5 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 25kB
        Buffers: shared hit=105
        ->  Bitmap Heap Scan on positions  (cost=5.78..683.36 rows=8 width=18) (actual time=0.045..0.102 rows=5 loops=1)
              Recheck Cond: (trading_account_id = '1009'::bigint)
              Filter: ((closed_at >= '2026-11-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone) AND ((status)::text = 'closed'::text))
              Rows Removed by Filter: 98
              Heap Blocks: exact=102
              Buffers: shared hit=105
              ->  Bitmap Index Scan on positions_trading_account_id_index  (cost=0.00..5.78 rows=181 width=0) (actual time=0.016..0.016 rows=103 loops=1)
                    Index Cond: (trading_account_id = '1009'::bigint)
                    Buffers: shared hit=3
Planning Time: 0.072 ms
Execution Time: 0.160 ms
```

### Typical account, 12 months

```
GroupAggregate  (cost=686.30..687.86 rows=29 width=78) (actual time=0.130..0.145 rows=21 loops=1)
  Group Key: symbol
  Buffers: shared hit=105
  ->  Sort  (cost=686.30..686.53 rows=90 width=18) (actual time=0.124..0.126 rows=56 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 27kB
        Buffers: shared hit=105
        ->  Bitmap Heap Scan on positions  (cost=5.80..683.38 rows=90 width=18) (actual time=0.026..0.104 rows=56 loops=1)
              Recheck Cond: (trading_account_id = '1009'::bigint)
              Filter: ((closed_at >= '2025-12-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone) AND ((status)::text = 'closed'::text))
              Rows Removed by Filter: 47
              Heap Blocks: exact=102
              Buffers: shared hit=105
              ->  Bitmap Index Scan on positions_trading_account_id_index  (cost=0.00..5.78 rows=181 width=0) (actual time=0.013..0.014 rows=103 loops=1)
                    Index Cond: (trading_account_id = '1009'::bigint)
                    Buffers: shared hit=3
Planning Time: 0.057 ms
Execution Time: 0.182 ms
```

## After the index

The planner switched to an Index Only Scan on `positions_closed_summary_idx`.
`Heap Fetches: 0` on every run after `VACUUM ANALYZE`.

### Heavy account, 1 month

```
GroupAggregate  (cost=4.68..4.86 rows=6 width=78) (actual time=0.043..0.055 rows=17 loops=1)
  Group Key: symbol
  Buffers: shared hit=4
  ->  Sort  (cost=4.68..4.70 rows=7 width=18) (actual time=0.039..0.040 rows=32 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 26kB
        Buffers: shared hit=4
        ->  Index Only Scan using positions_closed_summary_idx on positions  (cost=0.42..4.58 rows=7 width=18) (actual time=0.019..0.022 rows=32 loops=1)
              Index Cond: ((trading_account_id = '1'::bigint) AND (closed_at >= '2026-11-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone))
              Heap Fetches: 0
              Buffers: shared hit=4
Planning Time: 0.073 ms
Execution Time: 0.096 ms
```

### Heavy account, 12 months

```
Sort  (cost=8.49..8.56 rows=29 width=78) (actual time=0.336..0.338 rows=30 loops=1)
  Sort Key: symbol
  Sort Method: quicksort  Memory: 26kB
  Buffers: shared hit=8
  ->  HashAggregate  (cost=7.35..7.78 rows=29 width=78) (actual time=0.292..0.302 rows=30 loops=1)
        Group Key: symbol
        Batches: 1  Memory Usage: 48kB
        Buffers: shared hit=8
        ->  Index Only Scan using positions_closed_summary_idx on positions  (cost=0.42..6.45 rows=90 width=18) (actual time=0.038..0.122 rows=569 loops=1)
              Index Cond: ((trading_account_id = '1'::bigint) AND (closed_at >= '2025-12-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone))
              Heap Fetches: 0
              Buffers: shared hit=8
Planning Time: 0.142 ms
Execution Time: 0.407 ms
```

### Typical account, 1 month

```
GroupAggregate  (cost=4.68..4.86 rows=6 width=78) (actual time=0.041..0.044 rows=5 loops=1)
  Group Key: symbol
  Buffers: shared hit=4
  ->  Sort  (cost=4.68..4.70 rows=7 width=18) (actual time=0.034..0.035 rows=5 loops=1)
        Sort Key: symbol
        Sort Method: quicksort  Memory: 25kB
        Buffers: shared hit=4
        ->  Index Only Scan using positions_closed_summary_idx on positions  (cost=0.42..4.58 rows=7 width=18) (actual time=0.022..0.023 rows=5 loops=1)
              Index Cond: ((trading_account_id = '1009'::bigint) AND (closed_at >= '2026-11-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone))
              Heap Fetches: 0
              Buffers: shared hit=4
Planning Time: 0.083 ms
Execution Time: 0.082 ms
```

### Typical account, 12 months

```
Sort  (cost=8.49..8.56 rows=29 width=78) (actual time=0.088..0.089 rows=21 loops=1)
  Sort Key: symbol
  Sort Method: quicksort  Memory: 25kB
  Buffers: shared hit=4
  ->  HashAggregate  (cost=7.35..7.78 rows=29 width=78) (actual time=0.060..0.067 rows=21 loops=1)
        Group Key: symbol
        Batches: 1  Memory Usage: 32kB
        Buffers: shared hit=4
        ->  Index Only Scan using positions_closed_summary_idx on positions  (cost=0.42..6.45 rows=90 width=18) (actual time=0.027..0.033 rows=56 loops=1)
              Index Cond: ((trading_account_id = '1009'::bigint) AND (closed_at >= '2025-12-19 00:00:00+00'::timestamp with time zone) AND (closed_at < '2026-12-19 00:00:00+00'::timestamp with time zone))
              Heap Fetches: 0
              Buffers: shared hit=4
Planning Time: 0.138 ms
Execution Time: 0.143 ms
```

## What changed

| Case | Before | After |
| --- | --- | --- |
| Heavy, 1 month | Bitmap Heap Scan, 1,061 buffers, 0.984 ms | Index Only Scan, 4 buffers, 0.096 ms, Heap Fetches 0 |
| Heavy, 12 months | Bitmap Heap Scan, 1,061 buffers, 1.259 ms | Index Only Scan, 8 buffers, 0.407 ms, Heap Fetches 0 |
| Typical, 1 month | Bitmap Heap Scan, 105 buffers, 0.160 ms | Index Only Scan, 4 buffers, 0.082 ms, Heap Fetches 0 |
| Typical, 12 months | Bitmap Heap Scan, 105 buffers, 0.182 ms | Index Only Scan, 4 buffers, 0.143 ms, Heap Fetches 0 |

The old plan walked every row of the account through `positions_trading_account_id_index`,
then discarded open positions and closes outside the range. A heavy account paid about
1,058 heap blocks even for a one-month window.

The new index is ordered by `(trading_account_id, closed_at)`, so the range is an index
condition. `INCLUDE (symbol, volume, profit)` stores the aggregated columns in the leaf
pages, so the scan does not visit the heap. `Heap Fetches: 0` depends on the visibility
map: `VACUUM` (the seeder runs `VACUUM (ANALYZE)`) marks pages all-visible. Without that,
PostgreSQL would still fetch heap tuples to check visibility.

`WHERE status = 'closed'` keeps open positions out of the index. The summary never reads
them, and the live open-position list already has `positions_open_symbol_idx`.

At 1 million rows the unindexed query is already around 1 ms on this machine, because
one account still has only about a thousand rows. The index matters as history grows:
heap fetches scale with the account's full row count, while the covering index scales
with the rows inside the date range.

## Rejected or deferred alternatives

- **BRIN on `closed_at`.** Cheap to store, but it cannot filter by account. The summary
  is always for one account.
- **Monthly range partitioning.** Useful around 100 million rows, or when old months
  must be dropped. At 1 million rows it adds operational cost without changing the
  per-account access path.
- **Daily `account_symbol_daily_stats` rollup.** Fast for long ranges, but it needs
  maintenance on every close and only has day granularity. The covering index answers
  the current query without a second write path.
- **Cache the response in Redis.** Closed history is immutable, so a cache is safe for
  ranges that end in the past. It was deferred: the indexed query is already well under
  a millisecond, and a cache would still need invalidation for ranges that include today.

## Reproducing the plans

Keep `2026_12_19_000005_add_positions_closed_summary_index` as the latest migration.

```bash
docker compose exec app php artisan positions:seed-history
docker compose exec app php artisan ledger:verify
docker compose exec app php artisan migrate:rollback --step=1
docker compose exec postgres psql -U trade_ledger -d trade_ledger -c "VACUUM ANALYZE positions"
docker compose exec app php artisan perf:explain-summary 1 2026-11-19 2026-12-19
docker compose exec app php artisan migrate
docker compose exec postgres psql -U trade_ledger -d trade_ledger -c "VACUUM ANALYZE positions"
docker compose exec app php artisan perf:explain-summary 1 2026-11-19 2026-12-19
```
