# Task 3: Legacy SOAP pricing client

Brief: `task.md` section 5, Task 3. Response fixtures: `task.md` Appendix A2.
Decision D9: `docs/ai/architecture.md`.

There is no live pricing endpoint. The request shape is not in the brief: assume one
`GetQuotes` element containing one `Symbol` child per requested symbol, in the same
`urn:legacy-pricing:v1` namespace as the response. Record that in `JOURNEY.md`.

## Components (`src/app/Pricing/`)

- `Quote` (`final readonly`): `symbol`, `bid`, `ask` as decimal strings, `quotedAt` as
  `DateTimeImmutable`. `fromXml` reads text nodes. Never cast bid or ask with `(float)`.
- `PricingClient` interface: `getQuotes(array $symbols): array`. Symbols match the spec
  regex `^[A-Z0-9._]{1,32}$`. An empty list returns `[]` and calls nothing.
- `SoapPricingClient`: `Http::timeout(config timeout)->post` with the SOAP envelope.
  Maps each `px:Quote` to a `Quote`. A SOAP Fault (including one carried on HTTP 500),
  a timeout, or a connection error throws `PricingUnavailableException`. The fault string
  is the exception message. Unknown symbols are simply absent from the result.
- `CachedPricingClient` implements `PricingClient` and wraps `SoapPricingClient`. Bound
  as `PricingClient` in a service provider.
  - Cache key `pricing:quote:{symbol}` in Redis, TTL `pricing.cache_ttl_seconds` (5).
    Value is the quote JSON, or a miss sentinel when SOAP did not return that symbol.
    A miss is cached for the same TTL so a burst for an unknown symbol does not hammer
    the legacy service.
  - On a miss, `Cache::lock('pricing:fill:{symbol}')`, then re-read the cache. Call SOAP
    only for symbols that are still missing, in one request. Waiters block on the lock.
  - If the lock cannot be acquired within `pricing.lock_seconds`, or Redis is unavailable,
    throw `PricingUnavailableException`. Do not call SOAP on that path.
- Settings live in `src/config/trade_ledger.php` under `pricing`: `endpoint`, `timeout_seconds`
  (2), `cache_ttl_seconds` (5), `lock_seconds` (2). Env overrides with those defaults.
- Fixtures: `tests/Fixtures/pricing/get-quotes-success.xml` and `get-quotes-fault.xml`,
  copied from Appendix A2.

The positions API and the Task 5 widget do not call this client. Nothing in the required
widget columns comes from the legacy service.

## Acceptance checklist

- [ ] Success fixture maps to `Quote` values whose bid and ask are the exact strings from
      the XML (unit test, `Http::fake()`).
- [ ] A SOAP Fault throws `PricingUnavailableException` and does not write the cache (test).
- [ ] A timeout throws `PricingUnavailableException` (test).
- [ ] Two `getQuotes(['EURUSD'])` calls inside the TTL produce one HTTP request (test).
- [ ] A symbol omitted from the SOAP body is cached as a miss; the next call does not
      send HTTP (test).
- [ ] While the fill lock is already held, `getQuotes` throws and sends no HTTP (test).
- [ ] An invalid symbol throws before any HTTP call (test).
- [ ] Larastan clean.
- [ ] JOURNEY: request-envelope assumption, Redis lock is only for the cache fill.
