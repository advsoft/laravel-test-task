# Task 3: Legacy SOAP pricing client

Brief: `task.md` section 5, Task 3. Response fixtures: `task.md` Appendix A2.
Decision D9: `docs/ai/architecture.md`.

There is no live pricing endpoint. The request shape is not in the brief: assume one
`GetQuotes` element containing one `Symbol` child per requested symbol, in the same
`urn:legacy-pricing:v1` namespace as the response. `SOAPAction` is
`urn:legacy-pricing:v1/GetQuotes`. A Fault is recognised from the SOAP body, whatever
HTTP status carries it. Record those assumptions in `JOURNEY.md`.

## Components (`src/app/Pricing/`)

- `Quote` (`final readonly`): `symbol`, `bid`, `ask` as exact decimal strings, `quotedAt` as
  `CarbonImmutable` in UTC. `fromXml` reads namespaced children. Never cast bid or ask
  with `(float)`. Bid and ask must match the shared price pattern, be greater than 0,
  and bid must not exceed ask.
- `PricingClient` interface: `getQuotes(array $symbols): array` keyed by symbol, and
  `lookup(array $symbols): array` of `QuoteLookup` values. Symbols match
  `Position::SYMBOL_PATTERN`. An empty list returns `[]` and calls nothing.
- `QuoteLookup` (`final readonly`): optional `Quote` plus `QuoteSource` (`cache` or
  `soap`). `SoapPricingClient` always reports `soap`. `CachedPricingClient` reports
  `cache` when that symbol was already in the cache, including a cached miss, and
  `soap` when this call fetched it.
- `SoapPricingClient`: builds the envelope with `XMLWriter` and posts it with the `Http`
  facade (`ext-soap` is not used). Parses with `DOMXPath` and namespace URIs, not
  prefixes. Checks a `ConnectionException` as timeout or connection, then a `soap:Fault`
  in the body, then any other non-2xx status, then unparseable XML or a bad quote. All
  of those throw `PricingUnavailableException` with a `PricingFailureReason`. The fault
  string is the exception message. Quotes for symbols that were not requested are
  skipped before validation. Unknown requested symbols are simply absent from the result.
- `CachedPricingClient` implements `PricingClient` and wraps `SoapPricingClient`. Bound
  as `PricingClient` in `AppServiceProvider`.
  - Cache key `pricing:quote:{symbol}` on the configured store (Redis in the running
    stack), TTL `pricing.cache_ttl_seconds` (5). Value is a plain array, never a `Quote`
    object, because `serializable_classes` is false. A symbol omitted from the SOAP body
    is stored as `CachedQuoteState::Missing` for the same TTL.
  - On a miss, take `pricing:fill:{symbol}` locks in sorted symbol order, re-read the
    cache, and call SOAP only for symbols that are still missing, in one request.
    Waiters block on the lock. Locks are released in `finally`.
  - Lock TTL (`pricing.lock_ttl_seconds`, 5) is separate from lock wait
    (`pricing.lock_wait_seconds`, 4). Both must be greater than connect timeout plus
    request timeout. If the lock cannot be acquired, or Redis is unavailable, throw
    `PricingUnavailableException`. Do not call SOAP on that path.
- Settings live in `src/config/trade_ledger.php` under `pricing`: `endpoint`,
  `connect_timeout_seconds` (1), `timeout_seconds` (2), `cache_store` (`redis`),
  `cache_ttl_seconds` (5), `lock_ttl_seconds` (5), `lock_wait_seconds` (4).
  Env overrides with those defaults.
- Fixtures: `src/resources/fixtures/pricing/get-quotes-success.xml` and
  `get-quotes-fault.xml`, copied from Appendix A2. Tests read both. The local
  fake endpoint reads only the success fixture.
- `pricing:quotes {symbols*}` prints symbol, bid, ask, quoted-at and source
  (`cache` or `soap`). The source column is optional for the brief and is only
  for debugging and testing. On failure it prints the reason and exits non-zero.
  A requested symbol missing from the result also exits non-zero.
- `POST /_fake/legacy-pricing` is registered only when `APP_ENV` is `local` and
  returns the success fixture. It logs each hit. Other environments get 404.
  SOAP Faults are covered by tests with `Http::fake()`.

The positions API and the Task 5 widget do not call this client. Nothing in the required
widget columns comes from the legacy service. Floating profit for open positions is out
of scope.

## Acceptance checklist

- [x] Success fixture maps to `Quote` values whose bid and ask are the exact strings from
      the XML (unit test, `Http::fake()`).
- [x] A SOAP Fault throws `PricingUnavailableException` and does not write the cache (test).
- [x] A timeout throws `PricingUnavailableException` (test).
- [x] Two `getQuotes(['EURUSD'])` calls inside the TTL produce one HTTP request (test).
- [x] A symbol omitted from the SOAP body is cached as a miss; the next call does not
      send HTTP (test).
- [x] While the fill lock is already held, `getQuotes` throws and sends no HTTP (test).
- [x] An invalid symbol throws before any HTTP call (test).
- [x] `pricing:quotes` prints the fixture quotes; a fault exits non-zero (test).
- [x] `pricing:quotes` prints `soap` on the first call and `cache` on the second
      call inside the TTL (test).
- [x] The fake endpoint serves the success fixture in `local` and returns 404 otherwise (test).
- [x] Larastan clean.
- [x] JOURNEY: request-envelope assumption, Redis lock is only for the cache fill.
