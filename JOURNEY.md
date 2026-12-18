# Task 6: PHP Controller code review

Started from this one) A lot of comments actually, added a modified sample in docs/review/code-review-result.php.

# Rules, Docs, Plans

Wrote `docs/ai/` (requirements, spec, architecture, task plans) and pointed `.cursor/rules/` at it. Decisions live there, and they can change if implementation turns something up. `docs/performance.md` and `docs/frontend-migration.md` come later, with Task 4 and Task 5. Drafted with Cursor, then checked in discussion.

# Project & Infrastructure stub

Laravel lives in `src/`. `trades:consume` and `trades:retry` only join their groups until Task 2. Postgres for pgAdmin is `127.0.0.1:54320` because this machine already uses 5432–5434; containers use `postgres:5432`. Kafka is not published; Kafka UI is on port 8081. On Windows the PHP services run as root so the bind mount is writable; php-fpm workers run as `app`.