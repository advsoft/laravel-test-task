# Infrastructure: Laravel skeleton and Docker stack

Goal: a fresh clone starts the full stack with `docker compose up`, and
`docker compose exec app php artisan test` runs against PostgreSQL.
Services and startup order: see `docs/ai/architecture.md`.

## Files

- `compose.yaml`
- `docker/php/Dockerfile`, `docker/php/entrypoint.sh`, `docker/php/php.ini`
- `docker/nginx/default.conf`
- `docker/postgres/init/01-test-db.sh`, `docker/postgres/postgresql.conf`
- `src/.env.example`, `.dockerignore`, `.gitattributes`, `.editorconfig`, `src/.gitignore`
- `src/config/trade_ledger.php`

## Steps

1. Repo hygiene: `.gitattributes` with `* text=auto eol=lf` (shell scripts must stay LF inside
   containers), `.editorconfig`, `.gitignore`.
2. Scaffold Laravel 13 with a throwaway container:
   `docker run --rm -v ${PWD}:/app -w /app composer:2 create-project laravel/laravel src`,
   then move it into the repo root, keeping `docs/`, `task.md`, `JOURNEY.md`.
3. Install packages: `laravel/sanctum` (`php artisan install:api`), `mateusjunges/laravel-kafka`,
   `larastan/larastan` (dev). Check that the `rdkafka` extension builds on PHP 8.5 and that
   `mateusjunges/laravel-kafka` allows Laravel 13.
4. `docker/php/Dockerfile`: `FROM php:8.5-fpm`, `install-php-extensions pdo_pgsql redis rdkafka
   bcmath intl pcntl opcache zip`, copy Composer from `composer:2`, non-root user.
5. `docker/php/entrypoint.sh` for `init`: copy `.env.example` to `.env` if missing,
   `composer install`, `key:generate` if `APP_KEY` is empty, `migrate --force`, `db:seed --force`
   (seeder must be idempotent).
6. `compose.yaml` with the `x-app` anchor, healthchecks, `depends_on` conditions,
   `consumer` with `deploy.replicas: 2`, `retry-1` … `retry-4` with one replica each.
   `stop_grace_period` is `30s`, except `retry-4` which uses `45s` so a 25 s wait plus jitter
   can finish on shutdown.
7. Kafka: one Apache Kafka broker (`KAFKA_PROCESS_ROLES=broker,controller`, which is how the
   official Kafka 4 image runs a single node), listeners
   `PLAINTEXT://kafka:9092`, `auto.create.topics.enable=false`. The broker is not published to the host.
   `kafka-init` runs `kafka-topics.sh --create --if-not-exists` for
   `mt5.trade-events` (6 partitions), `mt5.trade-events.retry.1` … `.4` (6 partitions each) and
   `mt5.trade-events.dlq` (3 partitions).
8. PostgreSQL: init script creates `trade_ledger_test`; `postgresql.conf` sets
   `shared_buffers=256MB`, `work_mem=16MB`, `track_io_timing=on`.
9. `src/phpunit.xml`: `DB_CONNECTION=pgsql`, `DB_DATABASE=trade_ledger_test`,
   `BROADCAST_CONNECTION=null`, `QUEUE_CONNECTION=sync`.
10. `src/config/trade_ledger.php`: topic names, ingest and delay-retry consumer group ids, retry
    attempts and base delay, all read from env with defaults.
11. README: start, stop, reset (`docker compose down -v`), ports.

## Acceptance checklist

- [x] `docker compose down -v && docker compose up` finishes with all long-running services
      healthy and `init` and `kafka-init` exited with code 0.
- [x] `curl localhost:8080/up` returns 200.
- [x] kafka-ui on `localhost:8081` shows the events, delay-retry and DLQ topics, the `trade-ledger`
      group with 2 members, and `trade-ledger-retry-1` … `-4` with 1 member each.
- [x] `docker compose exec app php artisan test` passes using `trade_ledger_test`.
- [x] `docker compose exec app vendor/bin/phpstan analyse` is clean.
- [x] No secrets committed; `.env` is ignored.
- [x] README and JOURNEY updated.
