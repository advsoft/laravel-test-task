# Task 6: PHP Controller code review

Started from this one) A lot of comments actually, added a modified sample in docs/review/code-review-result.php.

# Rules, Docs, Plans

Wrote `docs/ai/` (requirements, spec, architecture, task plans) and pointed `.cursor/rules/` at it. Decisions live there, and they can change if implementation turns something up. `docs/performance.md` and `docs/frontend-migration.md` come later, with Task 4 and Task 5. Drafted with Cursor, then checked in discussion.

# Project & Infrastructure stub

Laravel lives in `src/`. `trades:consume` and `trades:retry` only join their groups until Task 2. Postgres for pgAdmin is `127.0.0.1:54320` because this machine already uses 5432–5434; containers use `postgres:5432`. Kafka is not published; Kafka UI is on port 8081. PHP services run as the image `app` user (uid 1000) so bind mounts stay writable on Linux/WSL.

# Task 1

Domain schema and models for clients, MT5 accounts, open/closed positions, and an append-only ledger (DB trigger plus model guards). Sanctum login and read APIs for balance, paginated open positions with optional symbol filter, and a shared JSON error shape. Owners only: policy returns 404 for other users' accounts; money and prices stay decimal strings end-to-end. Seeded demo users and feature tests; summary endpoint left for Task 4.

Scramble generates OpenAPI from the existing routes. Local UI is `/docs/api`; `docs/openapi.json` is the Postman import. A document transformer writes the shared error envelope and maps account `403` to `404`. Docs routes stay local-only; production gets `403`.