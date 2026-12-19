# Task 5: Frontend modernisation

Brief: `task.md` section 5, Task 5. The legacy widget is Appendix A3. API and broadcast
contracts: `docs/ai/trade-ledger-spec.md`, decisions D6, D8 and D10.

Decision: a custom element, `<positions-table>`. The file is an ES module only so the
page can load it with `<script type="module">`; that module registers the element.

The host page is still jQuery. The element connects and disconnects itself: adding the
tag fetches and subscribes, removing it closes the socket and stops the poll. The page
does not call `mount` or remember a teardown.

- Rejected: a plain ES module that exports `mount()`. Less code, but the jQuery page must
  start it and must tear it down, and the table stays in the host DOM where `#positions`
  selectors and styles still reach it.
- Rejected: React for this widget. Fine for a new page, and the brief allows it. Here it
  would put a second runtime inside the jQuery portal. A later React tree can still mount
  inside `<positions-table>`; the page keeps the tag. See D10.

## Component

- `src/public/js/positions-table.js`: `class PositionsTable extends HTMLElement`, registered
  with `customElements.define('positions-table', PositionsTable)`. Shadow DOM. `connectedCallback`
  loads and subscribes; `disconnectedCallback` closes the channel and clears the poll timer.
  Served as a static ES module. The PHP image has no Node, so this is not a Vite build.
- Attributes: `account-id` (internal `trading_accounts.id`, as in Task 1), `token`
  (Sanctum bearer; the demo page sets the property after login), `api-base` (default `/api`),
  optional `symbol`, `per-page` (default 10), Reverb host settings. The host page passes these.
  The legacy widget sent an MT5 login; this one does not.
- Columns: symbol, side, volume, open price, comment. Open positions only, which is what
  `GET /api/accounts/{id}/positions` returns. Request `per_page=10` and follow pagination
  until the last page. That loop is there to save time: this slice has no paginator UI.
  Open `profit` is always null, so there is no live profit column.
- Initial load is always that GET, with `Authorization: Bearer` and `Accept: application/json`.
- Static shell and row markup live in `<template>` elements and are cloned into the
  shadow DOM. `innerHTML` is used only to fill those templates with static markup.
  Every cell value, including `comment`, is written with `textContent`. No
  `insertAdjacentHTML`, and no string concatenation of API data into markup.
- Demo host: local-only `GET /portal`, a Blade page with a login form (`POST /api/login` using the
  seeded user) that sets the element token and account id. The page is the host; the element is the
  widget.

## Live updates

- Add a `reverb` service to `compose.yaml`: same app image, `php artisan reverb:start`,
  host port `8082` (8080 is nginx, 8081 is kafka-ui). Set `BROADCAST_CONNECTION=reverb`.
  PHP talks to `reverb:8080`; the browser uses `localhost:8082`.
- `/broadcasting/auth` uses `auth:sanctum`. `routes/channels.php` allows
  `accounts.{id}` only when the token's user owns that account.
- Browser: a small Pusher-protocol client against Reverb. Private channel `accounts.{accountId}`,
  event `position.updated` (`broadcastAs` is set in Task 2). laravel-echo is not used.
- On `position.updated`: insert or replace the row from the payload. If the payload status
  is closed, remove the row. The positions endpoint lists open positions only.
- Buffer `position.updated` while a GET snapshot is in flight, then replay those events
  on top of the snapshot. After the channel subscribe succeeds, refetch once so a trade
  that landed before the subscription is not missed.
- Polling fallback: on socket disconnect, refetch every 5 seconds. On reconnect, stop the
  timer. Record the 5 second choice in `JOURNEY.md`.

## `docs/frontend-migration.md` (one page at most)

- Replace one widget at a time on the live page. The custom element sits beside the jQuery
  table and reads the new API; the old `positions.php` stays until that page is cut over.
  The tag is the simple part. The caller still changes from `positions.php?login=` to a
  Sanctum token and the internal account id.
- A per-page switch, not a rewrite of the portal. The jQuery pages keep working. The
  widget does not reuse their CSS: the shadow DOM blocks it, on purpose, while both
  tables are on the page.
- `textContent` keeps `comment` as text. The shadow DOM keeps the widget's markup out of
  the portal's selectors.
- The same tag can later host a React tree. Replacing the tag with a React root would be
  a page edit.
- What would wait for a later slice: the rest of the portal, a shared design system,
  shared session state across widgets, removing jQuery. A custom element per widget is
  not assumed to stay the right split once those exist.

## Acceptance checklist

- [x] Owner can subscribe to `accounts.{id}`; another user gets 403 on `/broadcasting/auth` (test).
- [x] `positions-table.js` writes API values with `textContent`. `innerHTML` is only
      used to fill static `<template>` markup. No `insertAdjacentHTML`.
- [x] Manual: log in on `/portal`, open positions render. A simulated trade updates the
      row without a reload. A `comment` of `<img src=x onerror=alert(1)>` shows as text.
- [x] Manual: stop the `reverb` service, the table keeps updating by polling; start it
      again, polling stops.
- [x] `docs/frontend-migration.md` is one page or less.
- [x] README says how to open the widget and which port Reverb uses.
- [x] `trades:open` and `trades:close` publish one Kafka event so `/portal` can show a live row change.
- [x] JOURNEY: custom element, and why a plain module and React were rejected; token
      attribute; 5 second poll; walking every page instead of a paginator UI.
