# Trade Ledger: domain specification

## Glossary

- **Client / user:** a person who logs in to the portal. Owns one or more trading accounts.
- **Trading account:** an MT5 account identified by its `login` (bigint, unique). Holds a
  `balance` and a `currency`.
- **Position:** a trade on one symbol, identified by the MT5 `position_id` (ticket) within an
  account. Open until a `position.closed` event arrives.
- **Ledger entry:** an append-only record of one balance change. The balance of an account
  always equals the sum of its ledger entry amounts.
- **Event:** a message on Kafka topic `mt5.trade-events` produced by the MT5 bridge.
- **DLQ:** dead-letter topic `mt5.trade-events.dlq` for messages that cannot be applied.
- **Retry topic:** `mt5.trade-events.retry`. Transient failures are applied there by a
  separate consumer, up to 5 attempts, then dead-lettered. See `architecture.md` (D4),
  including the known busy-loop limitation of republishing not-due messages.

## Trade event (topic `mt5.trade-events`)

Message key: the account login as a string. Value: JSON.

```json
{
  "event_id": "8f14e45f-ceea-4f7a-9d1b-2a6c5e0b1a11",
  "event_type": "position.opened",
  "occurred_at": "2026-11-30T09:15:02.123Z",
  "login": 5012345,
  "position_id": 99887766,
  "symbol": "EURUSD",
  "side": "buy",
  "volume": "1.50",
  "price": "1.08432",
  "profit": "0.00",
  "currency": "USD",
  "comment": "optional free text from the trading terminal"
}
```

### Validation rules (anything else is a poison message and goes to the DLQ)

| Field | Rule |
| --- | --- |
| `event_id` | required, UUID |
| `event_type` | required, one of `position.opened`, `position.closed`, `balance.adjusted` (`EventType` enum) |
| `occurred_at` | required, ISO 8601 timestamp with timezone |
| `login` | required, positive integer, must match an existing trading account |
| `position_id` | positive integer for position events; `null` for `balance.adjusted` |
| `symbol` | `^[A-Z0-9._]{1,32}$` for position events; `null` for `balance.adjusted` |
| `side` | `buy` or `sell` (`PositionSide` enum) for position events; `null` for `balance.adjusted` |
| `volume` | decimal **string**, > 0, max 2 decimals for position events |
| `price` | decimal **string**, > 0, max 8 decimals for position events |
| `profit` | decimal **string**, may be negative, max 4 decimals; required for close and adjust |
| `currency` | required, 3 uppercase letters, must equal the account currency |
| `comment` | optional string, max 255 chars after trimming; stored as-is, escaped on output |

JSON numbers (not strings) for `volume`, `price` or `profit` are rejected: they may already
have lost precision.

## Event effects

| Event | Position | Balance / ledger |
| --- | --- | --- |
| `position.opened` | create the open position, or fill open data on an existing closed row | none |
| `position.closed` | close the position, or create it closed if the open has not arrived | `+profit`, ledger type `trade_profit` |
| `balance.adjusted` | none | `+profit` (the amount, may be negative), ledger type `balance_adjustment` |

## Position state machine (commutative merge)

Keyed by `(trading_account_id, position_id)`. Both arrival orders converge to the same row.

```mermaid
stateDiagram-v2
  [*] --> Open: opened
  [*] --> ClosedAwaitingOpen: closed arrives first
  Open --> Closed: closed
  ClosedAwaitingOpen --> Closed: opened (fill open_price, opened_at only)
  Closed --> Closed: any repeat (no-op)
```

`ClosedAwaitingOpen` is stored as `status = closed` with `open_price` and `opened_at` null.
A late `position.opened` never reopens a closed position and never changes the balance.

## Idempotency

Two layers. Both are required; neither replaces the other. Detail and the rejected
alternatives are in `architecture.md` (D2).

1. **Inbox (primary).** Table `events_inbox`, migration in Task 2, written in the same
   transaction as the business effect. `event_id` is the primary key.
   `INSERT ... ON CONFLICT DO NOTHING` with zero rows means this `event_id` was already
   processed: commit no business writes. The row stores `payload_sha256` of the raw
   payload; the same id with a different body is logged and still skipped (first body
   wins). Dead-lettered events are not inserted, so a replay from the DLQ can still apply.
2. **Domain constraints (backstop), created in Task 1.** These hold even if the inbox
   check is skipped, and they also stop a second close that arrives under a new `event_id`:
   - `ledger_entries.event_id` unique. The ledger row is inserted with
     `ON CONFLICT DO NOTHING`; the balance changes only when that insert writes a row.
   - unique `(trading_account_id, position_id)`.
   - a close sets `close_event_id` only while it is null, and credits profit only when
     that write closes the position.
   - an open fills `open_price`, `opened_at` and `open_event_id` only while they are
     null, and never changes the balance.

## Invariants

1. Processing the same `event_id` twice changes nothing (`events_inbox` primary key).
   The first payload wins when the body differs.
2. `trading_accounts.balance = SUM(ledger_entries.amount)` per account.
3. Each ledger entry stores `balance_after`; entries are never updated or deleted
   (enforced by a PostgreSQL trigger and the model).
4. At most one ledger entry per `event_id` (unique constraint).
5. A position is closed at most once; its realised profit is credited exactly once,
   including when a second close arrives with a different `event_id`.

`php artisan ledger:verify` checks invariants 2 and 4 and exits non-zero on violation.

## REST API

All endpoints are under `/api`, return JSON and use Sanctum bearer tokens.
`{account}` is the internal `trading_accounts.id` (assumption, recorded in `JOURNEY.md`).
Money and prices are always strings.

| Method and path | Description |
| --- | --- |
| `POST /api/login` | body `{email, password}` returns `{token, token_type: "Bearer"}`; throttled to 5 per minute |
| `GET /api/accounts/{account}` | account details and current balance |
| `GET /api/accounts/{account}/positions?symbol=&page=&per_page=` | open positions, optional exact symbol filter, paginated (`per_page` 1-100, default 50) |
| `GET /api/accounts/{account}/summary?from=&to=` | per-symbol trade count, total volume and realised profit of closed positions in `[from, to)` |

Example account response:

```json
{
  "data": {
    "id": 12,
    "login": 5012345,
    "currency": "USD",
    "balance": "10250.5000",
    "created_at": "2026-12-01T10:00:00Z"
  }
}
```

Example summary response:

```json
{
  "data": [
    {"symbol": "EURUSD", "trade_count": 42, "total_volume": "63.50", "realised_profit": "1250.7500"}
  ],
  "meta": {"from": "2026-11-01", "to": "2026-12-01"}
}
```

### Error format (all errors)

```json
{
  "error": {
    "code": "validation_failed",
    "message": "The given data was invalid.",
    "details": {"symbol": ["The symbol format is invalid."]}
  }
}
```

| HTTP | `code` (`ApiErrorCode` enum) | When |
| --- | --- | --- |
| 401 | `unauthenticated` | missing or invalid token, bad login credentials |
| 404 | `not_found` | unknown resource **or another client's account** (no enumeration) |
| 422 | `validation_failed` | Form Request validation; `details` holds field errors |
| 429 | `too_many_requests` | throttled |
| 403 | `forbidden` | authenticated but not allowed, when the response is not hidden as 404 |
| 405 | `method_not_allowed` | HTTP method not registered for the path |
| 500 | `server_error` | anything unexpected; no stack trace outside debug mode |
