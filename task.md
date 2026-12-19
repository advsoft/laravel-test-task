## Senior Full-Stack Laravel Developer: Technical Test

---

## 3. The scenario: Trade Ledger

Our brokerage receives trade events from a MetaTrader 5 bridge over Kafka. Each event changes a client's open positions and, on close, their account balance. Clients watch their positions live in a client portal page that is still built in jQuery. Prices for display come from a legacy SOAP pricing service.

You will build **Trade Ledger**, a small Laravel service that ingests those events reliably, keeps balances correct under load, serves them through a secure API, and replaces the legacy positions widget with a modern, reusable component.

---

## 4. Technical requirements

* PHP 8.5 and Laravel 13.
* PostgreSQL 15+ as the primary database.
* Redis or Valkey for caching, queues and locking.
* Apache Kafka or Redpanda for messaging. Any maintained PHP Kafka client is fine (for example `mateusjunges/laravel-kafka` on top of `php-rdkafka`).
* Everything must start with a single `docker compose up` (app, database, Redis, Kafka, and anything else you add).
* Automated tests runnable with `docker compose exec app php artisan test`.
* Store money and prices as exact decimals (strings or `NUMERIC`), never floats.

---

## 5. Tasks

Tasks 1 to 7 are core. Do them in any order. The stretch goals are optional and only count in your favour.

### Task 1: Domain model and REST API
* Migrations and Eloquent models for `users` (clients), `trading_accounts` (one user can have several, identified by an MT5 login), `positions` and `ledger_entries` (an append-only record of every balance change).
* Token authentication with Laravel Sanctum: `POST /api/login` returns a token.
* `GET /api/accounts/{id}`: account details and current balance.
* `GET /api/accounts/{id}/positions`: open positions, optionally filtered by symbol.
* `GET /api/accounts/{id}/summary?from=&to=`: see Task 4.
* A client may only ever see their own accounts. Use form requests, API resources, policies and a consistent JSON error format.

### Task 2: Resilient Kafka ingestion
* Consume the topic `mt5.trade-events` (event format in Appendix A1) and apply each event to positions and balances.
* **Idempotent:** the bridge re-delivers. Processing the same `event_id` twice must change nothing.
* **Correct under concurrency:** run at least two consumer instances. Balance updates must be atomic and never lose an update. Explain your choice of database transactions, row locks and/or Redis distributed locks, and why.
* **Ordering:** events are keyed by login. Handle a `position.closed` that arrives before its `position.opened` without corrupting data, and explain your approach.
* **Retries:** transient failures (for example the database is briefly unavailable) are retried with exponential backoff, at most 5 attempts, then sent to `mt5.trade-events.dlq` with the reason attached.
* **Poison messages:** malformed or invalid events go straight to the dead-letter topic and do not block the partition.
* **Simulator:** an Artisan command `php artisan trades:simulate --count=500` that produces realistic events, including duplicates, out-of-order events and a few malformed ones.
* When an event is applied, broadcast a `PositionUpdated` event for Task 5.

### Task 3: Legacy SOAP pricing client
* Build a pricing client behind an interface that calls the legacy SOAP `GetQuotes` operation and maps the response (Appendix A2) to typed DTOs.
* Handle SOAP Faults and timeouts cleanly, with a clear domain exception.
* Cache quotes in Redis with a 5-second TTL, and make sure a burst of requests for the same symbol does not stampede the legacy service.
* There is no live endpoint. Use the XML fixtures with `Http::fake()` or a stub, and cover the behaviour with unit tests.

### Task 4: PostgreSQL performance
* Implement the summary endpoint: per symbol, return trade count, total volume and realised profit for closed positions in the date range.
* Add a seeder or command that loads at least 1 million closed positions across a realistic number of accounts and symbols.
* Make the endpoint fast at that volume. In `docs/performance.md`, show the query, your schema and index choices, and `EXPLAIN (ANALYZE, BUFFERS)` output before and after, with a short explanation of what changed and why.

### Task 5: Frontend modernisation
* Appendix A3 is the current jQuery positions widget. Rebuild it as a reusable component that consumes your Task 1 API. Vanilla JavaScript (ES modules or a Web Component) is preferred because it matches how we will migrate. React is acceptable if you explain why.
* Show updates live using Laravel Reverb (or another WebSocket server) and the `PositionUpdated` broadcast, with a polling fallback if the socket drops.
* Treat all data, including the free-text `comment` field, as untrusted.
* Write `docs/frontend-migration.md` (one page at most): how you would migrate a large jQuery client portal to components incrementally, without a big-bang rewrite and without breaking live clients.

### Task 6: Code review
* Appendix A4 is a pull request from a mid-level developer. In `docs/code-review.md`, write the review you would leave: each issue, why it matters, its severity, and a suggested fix. Finish with a corrected version of the code. Write it the way you would actually speak to a colleague. Spend about 30 minutes.

### Task 7: Git history and the Journey log
* See section 6. This is a core task and carries real marks.

### Stretch goals (optional)
* Observability: structured logs with a correlation id per event, a health endpoint and a way to see consumer lag.
* GitHub Actions CI running tests and static analysis (for example PHPStan or Larastan).
* Rate limiting and security headers on the API.
* A short note on what would change if events came from MetaTrader 4 or Iress instead of MetaTrader 5.

---

## 6. Submission requirements

### Your GitHub repository
* Public repository, with your work committed as you go. Do not squash everything into one commit at the end: we read the history to understand how you worked.
* Small, focused commits with meaningful messages. Feature branches and pull requests into main are welcome.
* No secrets committed. Provide `.env.example`.
* `README.md`: how to start the stack, run the tests, run the simulator, and log in with seeded credentials.

### JOURNEY.md: document the journey
Add a `JOURNEY.md` at the root of the repository that tells us how you got from a blank repo to your submission. Please include:
* **Timeline:** a running log with rough timestamps of what you worked on, in the order you did it.
* **Plan and estimates:** how you broke the work down at the start, your time estimate per task, and how the actual time compared.
* **Decisions and trade-offs:** the important choices (locking strategy, schema, indexing, frontend approach) and the alternatives you rejected.
* **Problems and how you solved them:** what went wrong, how you investigated, and what you learned.
* **Assumptions:** anything you had to decide because the brief did not say.
* **What is unfinished**, and what you would do next with another day, and before putting this in production.
* **AI usage:** what tools you used, for what, and how you verified the output.

---

## 7. What happens next

If your submission progresses, we will finally invite you to a 60 minute technical and product interview with our engineering team. You will walk us through your repository and Journey log, and we will discuss your decisions and how you would extend the system.

---

## Appendices

### Appendix A1: Trade event format (topic `mt5.trade-events`)

Message key: the account login as a string. Value: JSON. Amounts and prices are strings to keep exact precision. `comment` is free text from the trading terminal and is untrusted.

```json
{
  "event_id": "8f14e45f-ceea-4f7a-9d1b-2a6c5e0b1a11",
  "event_type": "position.opened", // position.opened | position.closed | balance.adjusted
  "occurred_at": "2026-11-30T09:15:02.123Z",
  "login": 5012345,
  "position_id": 99887766,          // null for balance.adjusted
  "symbol": "EURUSD",               // null for balance.adjusted
  "side": "buy",                    // buy | sell; null for balance.adjusted
  "volume": "1.50",                 // lots
  "price": "1.08432",               // open price, or close price on position.closed
  "profit": "0.00",                 // realised profit on position.closed; amount on balance.adjusted
  "currency": "USD",
  "comment": "optional free text from the trading terminal"
}
```

### Appendix A2: Legacy SOAP pricing fixtures

**Successful `GetQuotes` response:**

```xml
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"
               xmlns:px="urn:legacy-pricing:v1">
  <soap:Body>
    <px:GetQuotesResponse>
      <px:Quote>
        <px:Symbol>EURUSD</px:Symbol>
        <px:Bid>1.08430</px:Bid>
        <px:Ask>1.08434</px:Ask>
        <px:Timestamp>2026-11-30T09:15:02Z</px:Timestamp>
      </px:Quote>
      <px:Quote>
        <px:Symbol>XAUUSD</px:Symbol>
        <px:Bid>2651.20</px:Bid>
        <px:Ask>2651.55</px:Ask>
        <px:Timestamp>2026-11-30T09:15:02Z</px:Timestamp>
      </px:Quote>
    </px:GetQuotesResponse>
  </soap:Body>
</soap:Envelope>
```

**Fault response:**

```xml
<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/">
  <soap:Body>
    <soap:Fault>
      <faultcode>soap:Server</faultcode>
      <faultstring>Pricing engine unavailable</faultstring>
    </soap:Fault>
  </soap:Body>
</soap:Envelope>
```

### Appendix A3: Legacy jQuery positions widget

```html
<input id="login" value="5012345">
<table id="positions"><tbody></tbody></table>
<script>
$(function () {
  function load() {
    $.get('/portal/positions.php?login=' + $('#login').val(), function (data) {
      var html = '';
      for (var i = 0; i < data.length; i++) {
        html += '<tr><td>' + data[i].symbol + '</td><td>' + data[i].volume +
          '</td><td>' + data[i].open_price + '</td><td>' + data[i].comment +
          '</td><td class="' + (data[i].profit < 0 ? 'red' : 'green') + '">' +
          data[i].profit + '</td></tr>';
      }
      $('#positions tbody').html(html);
    });
  }
  load();
  setInterval(load, 1000);
});
</script>
```

### Appendix A4: Pull request for review

```php
<?php

namespace App\Http\Controllers;

use App\Models\TradingAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountController extends Controller
{
    public function update(Request $request, $id)
    {
        $account = TradingAccount::find($id);
        $account->update($request->all());
        return $account;
    }

    public function statement(Request $request)
    {
        $rows = DB::select("SELECT * FROM positions WHERE account_id = $request->account_id AND closed_at >= '" . $request->from . "'");
        $total = 0;
        foreach ($rows as $row) {
            $account = TradingAccount::find($row->account_id);
            $total += $row->profit * $account->fx_rate;
        }
        Log::info('Statement generated', $request->all());
        return response()->json(['rows' => $rows, 'total' => $total]);
    }

    public function withdraw(Request $request, $id)
    {
        $account = TradingAccount::find($id);
        if ($account->balance >= $request->amount) {
            $this->paymentProvider->payout($account, $request->amount);
            $account->balance = $account->balance - $request->amount;
            $account->save();
        }
        return ['ok' => true];
    }
}
```