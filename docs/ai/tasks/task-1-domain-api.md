# Task 1: Domain model and REST API

Brief: `task.md` section 5, Task 1. Contracts: `docs/ai/trade-ledger-spec.md`.

## Schema (migrations)

- `users`: Laravel default.
- `trading_accounts`: `id`, `user_id` (FK, indexed), `login bigint unique`, `currency char(3)`,
  `balance numeric(20,4) default 0`, timestamps. No `CHECK (balance >= 0)`: MT5 balances can
  go negative after a loss (assumption, record in `JOURNEY.md`).
- `positions`: `id`, `trading_account_id` (FK), `position_id bigint`, `symbol varchar(32)`,
  `side varchar(4)`, `volume numeric(12,2)`, `open_price numeric(20,8) null`,
  `close_price numeric(20,8) null`, `profit numeric(20,4) null`, `status varchar(16)`,
  `opened_at timestamptz null`, `closed_at timestamptz null`, `comment text null`,
  `open_event_id uuid null`, `close_event_id uuid null`, timestamps.
  - unique `(trading_account_id, position_id)` (idempotency backstop: one row per ticket)
  - partial index `(trading_account_id, symbol) WHERE status = 'open'` for the positions endpoint
- `ledger_entries`: `id`, `trading_account_id` (FK, indexed), `event_id uuid unique`,
  `type varchar(32)`, `amount numeric(20,4)`, `balance_after numeric(20,4)`,
  `position_id bigint null`, `occurred_at timestamptz`, `created_at`. No `updated_at`.
  - `event_id` unique is the idempotency backstop for credits (see the spec). Task 2
    inserts the ledger row first and changes the balance only when that insert writes a row.
  - trigger `ledger_entries_append_only` raises an exception on `UPDATE` or `DELETE`.
- Do not create `events_inbox` here. Its migration belongs to Task 2.
- Use `timestampTz` everywhere; all times are UTC.

## Code

- Enums: `PositionSide`, `PositionStatus`, `LedgerEntryType`, `ApiErrorCode`.
- `App\Casts\DecimalString`: keeps values as normalized decimal strings; rejects floats.
- Models with typed relations: `User hasMany TradingAccount`,
  `TradingAccount hasMany Position, LedgerEntry`. `LedgerEntry` throws on `updating` and `deleting`.
  Explicit `$fillable`; `balance` is not mass-assignable.
- Factories for every model.
- `DatabaseSeeder`: idempotent (`updateOrCreate`), 3 demo users (`demo1@example.com` and so on,
  password `password`), 2 to 3 accounts each with fixed logins starting at `5012345`.
  These logins are reused by `trades:simulate`.

## API

- `routes/api.php`:
  - `POST /login` -> `Api\AuthController@login`, `throttle:login` (5 per minute per email + IP).
  - group `auth:sanctum`:
    - `GET /accounts/{account}` -> `Api\TradingAccountController@show`
    - `GET /accounts/{account}/positions` -> `Api\PositionController@index`
- `GET /accounts/{account}/summary` is registered in Task 4, including its other-client 404 test.
- Form Requests: `LoginRequest` (email, password),
  `ListPositionsRequest` (`symbol` optional, same regex as the spec, `per_page` 1-100).
- Resources: `TradingAccountResource`, `PositionResource` (money as strings, `comment` as
  plain string; escaping is the client's job and is tested in Task 5).
- `TradingAccountPolicy::view(User, TradingAccount)`: owner allowed, otherwise
  `Response::denyAsNotFound()`. `TradingAccountController` calls `Gate::authorize('view', $account)`;
  `ListPositionsRequest::authorize()` does the same before validation so a foreign account with
  an invalid `symbol` still returns 404, not 422.
- Error envelope in `src/bootstrap/app.php` `withExceptions()` for `api/*` requests: map
  `ValidationException`, `AuthenticationException`, `ModelNotFoundException` /
  `NotFoundHttpException`, `ThrottleRequestsException` and the fallback to the format and
  codes in the spec. Always JSON for `api/*` (`shouldRenderJsonWhen`).

## Acceptance checklist

- [x] Migrations run cleanly from scratch and roll back.
- [x] Updating or deleting a `ledger_entries` row fails at the DB level (tested).
- [x] `POST /api/login` returns a token for seeded credentials; wrong password returns 401
      in the error envelope; the 6th attempt in a minute returns 429.
- [x] `GET /api/accounts/{id}` returns the account with `balance` as a string.
- [x] Another user's account returns 404 `not_found` on both account endpoints.
- [x] `GET /api/accounts/{id}/positions?symbol=EURUSD` returns only open EURUSD positions,
      paginated; invalid symbol returns 422 `validation_failed` with field details.
- [x] Missing token returns 401 `unauthenticated`.
- [x] Feature tests cover all of the above; Larastan clean.
- [x] JOURNEY: schema decisions, 404-vs-403, `{account}` is the internal id, negative balances.
