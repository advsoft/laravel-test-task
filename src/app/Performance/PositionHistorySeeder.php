<?php

declare(strict_types=1);

namespace App\Performance;

use App\Enums\LedgerEntryType;
use App\Enums\PositionSide;
use App\Enums\PositionStatus;
use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

final class PositionHistorySeeder
{
    public const string PERF_EMAIL = 'perf@example.com';

    public const string PERF_NAME = 'Perf User';

    public const int FIRST_LOGIN = 6_000_000;

    private const int HEAVY_ACCOUNT_PERCENT = 10;

    public function __construct(
        private HistorySymbols $symbols,
    ) {}

    public function seed(
        int $rows,
        int $accounts,
        int $symbols,
        int $months,
        int $chunk,
        int $seed,
        bool $vacuum,
    ): void {
        $this->assertPositive($rows, 'rows');
        $this->assertPositive($accounts, 'accounts');
        $this->assertPositive($symbols, 'symbols');
        $this->assertPositive($months, 'months');
        $this->assertPositive($chunk, 'chunk');

        $historySymbols = $this->symbols->take($symbols);
        $accountIds = $this->ensureAccounts($accounts);
        $this->prepareTempTables($accountIds, $historySymbols);
        $this->setSeed($seed);

        $remaining = $rows;
        $nextPositionId = $this->nextPositionId();
        $heavyCount = $this->heavyCount(count($accountIds));
        $accountCount = count($accountIds);
        $poolSize = $this->poolSize($historySymbols);

        while ($remaining > 0) {
            $size = min($chunk, $remaining);
            $this->insertChunk($size, $months, $nextPositionId, $heavyCount, $accountCount, $poolSize);
            $nextPositionId += $size;
            $remaining -= $size;
        }

        $this->dropTempTables();

        if ($vacuum) {
            DB::unprepared('VACUUM (ANALYZE) positions, ledger_entries');
        }
    }

    /**
     * @return list<int>
     */
    private function ensureAccounts(int $accounts): array
    {
        $user = User::query()->updateOrCreate(
            ['email' => self::PERF_EMAIL],
            [
                'name' => self::PERF_NAME,
                'password' => DatabaseSeeder::DEMO_PASSWORD,
            ],
        );

        $demoLogins = [];

        foreach (DatabaseSeeder::DEMO_USERS as $demoUser) {
            foreach ($demoUser['logins'] as $login) {
                $demoLogins[] = $login;
            }
        }

        $demoIds = TradingAccount::query()
            ->whereIn('login', $demoLogins)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $ids = array_values(array_slice($demoIds, 0, $accounts));
        $missing = $accounts - count($ids);

        if ($missing > 0) {
            $this->insertPerfAccounts($user->id, $missing);
            $perfIds = TradingAccount::query()
                ->where('user_id', $user->id)
                ->where('login', '>=', self::FIRST_LOGIN)
                ->orderBy('login')
                ->limit($missing)
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

            $ids = array_values([...$ids, ...$perfIds]);
        }

        if ($ids === [] || count($ids) !== $accounts) {
            throw new RuntimeException('Failed to prepare the requested number of seed accounts.');
        }

        return $ids;
    }

    private function insertPerfAccounts(int $userId, int $count): void
    {
        $existing = TradingAccount::query()
            ->where('login', '>=', self::FIRST_LOGIN)
            ->where('login', '<', self::FIRST_LOGIN + $count)
            ->count();

        if ($existing >= $count) {
            return;
        }

        DB::insert(
            <<<'SQL'
            INSERT INTO trading_accounts (user_id, login, currency, balance, created_at, updated_at)
            SELECT ?, ? + gs.n, ?, 0, NOW(), NOW()
            FROM generate_series(0, ? - 1) AS gs(n)
            ON CONFLICT (login) DO NOTHING
            SQL,
            [$userId, self::FIRST_LOGIN, DatabaseSeeder::DEMO_CURRENCY, $count],
        );
    }

    /**
     * @param  list<int>  $accountIds
     * @param  list<HistorySymbol>  $historySymbols
     */
    private function prepareTempTables(array $accountIds, array $historySymbols): void
    {
        $this->dropTempTables();

        DB::unprepared(
            <<<'SQL'
            CREATE TEMP TABLE seed_accounts (
                rn integer PRIMARY KEY,
                id bigint NOT NULL,
                heavy boolean NOT NULL
            );
            CREATE TEMP TABLE seed_heavy (
                rn integer PRIMARY KEY,
                id bigint NOT NULL
            );
            CREATE TEMP TABLE seed_symbol_pool (
                rn integer PRIMARY KEY,
                symbol varchar(32) NOT NULL,
                base_price numeric(20, 8) NOT NULL,
                price_scale integer NOT NULL
            );
            SQL,
        );

        $heavyCount = $this->heavyCount(count($accountIds));

        foreach ($accountIds as $index => $accountId) {
            $rn = $index + 1;
            DB::insert(
                'INSERT INTO seed_accounts (rn, id, heavy) VALUES (?, ?, ?)',
                [$rn, $accountId, $rn <= $heavyCount],
            );
        }

        DB::unprepared(
            <<<'SQL'
            INSERT INTO seed_heavy (rn, id)
            SELECT ROW_NUMBER() OVER (ORDER BY rn), id
            FROM seed_accounts
            WHERE heavy
            SQL,
        );

        $poolRn = 1;

        foreach ($historySymbols as $symbol) {
            for ($weight = 0; $weight < $symbol->weight; $weight++) {
                DB::insert(
                    'INSERT INTO seed_symbol_pool (rn, symbol, base_price, price_scale) VALUES (?, ?, ?, ?)',
                    [$poolRn, $symbol->symbol, $symbol->basePrice, $symbol->priceScale],
                );
                $poolRn++;
            }
        }
    }

    private function setSeed(int $seed): void
    {
        $bucket = $seed % 10_000;
        $seedValue = bcdiv((string) $bucket, '10000', 4);
        DB::select('SELECT setseed(?)', [$seedValue]);
    }

    private function nextPositionId(): int
    {
        $max = DB::table('positions')->max('position_id');

        if ($max === null) {
            return 1;
        }

        if (is_int($max)) {
            return $max + 1;
        }

        if (is_string($max) && preg_match('/^\d+$/', $max) === 1) {
            return ((int) $max) + 1;
        }

        throw new RuntimeException('Existing position_id must be an integer.');
    }

    private function insertChunk(
        int $size,
        int $months,
        int $nextPositionId,
        int $heavyCount,
        int $accountCount,
        int $poolSize,
    ): void {
        DB::transaction(function () use ($size, $months, $nextPositionId, $heavyCount, $accountCount, $poolSize): void {
            DB::select(
                'SELECT id FROM trading_accounts WHERE id IN (SELECT id FROM seed_accounts) ORDER BY id FOR UPDATE',
            );

            DB::statement(
                <<<'SQL'
                WITH draws AS (
                    SELECT
                        gs.n,
                        random() < 0.5 AS use_heavy,
                        1 + floor(random() * ?)::integer AS heavy_rn,
                        1 + floor(random() * ?)::integer AS account_rn,
                        1 + floor(random() * ?)::integer AS pool_rn,
                        CASE WHEN random() < 0.5 THEN ? ELSE ? END AS side,
                        ((1 + floor(random() * 500))::numeric / 100)::numeric(12, 2) AS volume,
                        (NOW() - ((random()::numeric * ?::numeric) * INTERVAL '1 month')) AS closed_at,
                        (((floor(random() * 200001) - 100000)::numeric) / 100)::numeric(20, 4) AS profit
                    FROM generate_series(1, ?) AS gs(n)
                ),
                picked AS (
                    SELECT
                        draws.n,
                        CASE
                            WHEN draws.use_heavy THEN heavy.id
                            ELSE accounts.id
                        END AS trading_account_id,
                        pool.symbol,
                        pool.base_price,
                        pool.price_scale,
                        draws.side,
                        draws.volume,
                        draws.closed_at,
                        draws.profit
                    FROM draws
                    INNER JOIN seed_heavy AS heavy ON heavy.rn = draws.heavy_rn
                    INNER JOIN seed_accounts AS accounts ON accounts.rn = draws.account_rn
                    INNER JOIN seed_symbol_pool AS pool ON pool.rn = draws.pool_rn
                ),
                inserted AS (
                    INSERT INTO positions (
                        trading_account_id,
                        position_id,
                        symbol,
                        side,
                        volume,
                        open_price,
                        close_price,
                        profit,
                        status,
                        opened_at,
                        closed_at,
                        comment,
                        open_event_id,
                        close_event_id,
                        created_at,
                        updated_at
                    )
                    SELECT
                        picked.trading_account_id,
                        ? + picked.n - 1,
                        picked.symbol,
                        picked.side,
                        picked.volume,
                        ROUND(picked.base_price, picked.price_scale),
                        ROUND(picked.base_price, picked.price_scale),
                        picked.profit,
                        ?,
                        picked.closed_at - INTERVAL '2 hours',
                        picked.closed_at,
                        NULL,
                        gen_random_uuid(),
                        gen_random_uuid(),
                        NOW(),
                        NOW()
                    FROM picked
                    RETURNING trading_account_id, position_id, profit, closed_at, close_event_id
                ),
                numbered AS (
                    SELECT
                        inserted.trading_account_id,
                        inserted.position_id,
                        inserted.profit,
                        inserted.closed_at,
                        inserted.close_event_id,
                        trading_accounts.balance
                            + SUM(inserted.profit) OVER (
                                PARTITION BY inserted.trading_account_id
                                ORDER BY inserted.closed_at, inserted.position_id
                            ) AS balance_after
                    FROM inserted
                    INNER JOIN trading_accounts
                        ON trading_accounts.id = inserted.trading_account_id
                ),
                ledger AS (
                    INSERT INTO ledger_entries (
                        trading_account_id,
                        event_id,
                        type,
                        amount,
                        balance_after,
                        position_id,
                        occurred_at,
                        created_at
                    )
                    SELECT
                        numbered.trading_account_id,
                        numbered.close_event_id,
                        ?,
                        numbered.profit,
                        numbered.balance_after,
                        numbered.position_id,
                        numbered.closed_at,
                        NOW()
                    FROM numbered
                    RETURNING trading_account_id, amount
                ),
                sums AS (
                    SELECT trading_account_id, SUM(amount) AS chunk_sum
                    FROM ledger
                    GROUP BY trading_account_id
                )
                UPDATE trading_accounts
                SET balance = trading_accounts.balance + sums.chunk_sum,
                    updated_at = NOW()
                FROM sums
                WHERE trading_accounts.id = sums.trading_account_id
                SQL,
                [
                    $heavyCount,
                    $accountCount,
                    $poolSize,
                    PositionSide::Buy->value,
                    PositionSide::Sell->value,
                    $months,
                    $size,
                    $nextPositionId,
                    PositionStatus::Closed->value,
                    LedgerEntryType::TradeProfit->value,
                ],
            );
        });
    }

    private function dropTempTables(): void
    {
        DB::unprepared(
            <<<'SQL'
            DROP TABLE IF EXISTS seed_symbol_pool;
            DROP TABLE IF EXISTS seed_heavy;
            DROP TABLE IF EXISTS seed_accounts;
            SQL,
        );
    }

    /**
     * @param  list<HistorySymbol>  $historySymbols
     */
    private function poolSize(array $historySymbols): int
    {
        $size = 0;

        foreach ($historySymbols as $symbol) {
            $size += $symbol->weight;
        }

        if ($size < 1) {
            throw new RuntimeException('Symbol pool must not be empty.');
        }

        return $size;
    }

    private function heavyCount(int $accounts): int
    {
        return max(1, intdiv($accounts * self::HEAVY_ACCOUNT_PERCENT, 100));
    }

    private function assertPositive(int $value, string $name): void
    {
        if ($value < 1) {
            throw new InvalidArgumentException("{$name} must be a positive integer.");
        }
    }
}
