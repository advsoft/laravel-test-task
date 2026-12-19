<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Position;
use App\Models\TradingAccount;
use App\Performance\HistorySymbols;
use App\Performance\PositionHistorySeeder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SeedPositionHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_small_seed_keeps_ledger_invariants_and_skew(): void
    {
        $this->artisan('positions:seed-history', [
            '--rows' => 2000,
            '--accounts' => 20,
            '--symbols' => 5,
            '--months' => 24,
            '--chunk' => 500,
            '--seed' => 42,
            '--skip-vacuum' => true,
        ])->assertSuccessful();

        $this->assertSame(20, TradingAccount::query()->count());
        $this->assertSame(2000, Position::query()->where('status', 'closed')->count());
        $this->assertSame(0, Position::query()->where('status', 'open')->count());

        $symbols = Position::query()->distinct()->orderBy('symbol')->pluck('symbol')->all();
        $expected = array_map(
            static fn ($symbol): string => $symbol->symbol,
            app(HistorySymbols::class)->take(5),
        );
        sort($expected);
        $this->assertSame($expected, $symbols);

        $oldest = CarbonImmutable::now('UTC')->subMonths(24)->subDay();
        $newest = CarbonImmutable::now('UTC')->addMinute();
        $this->assertSame(
            0,
            Position::query()
                ->where(function ($query) use ($oldest, $newest): void {
                    $query->where('closed_at', '<', $oldest)->orWhere('closed_at', '>', $newest);
                })
                ->count(),
        );

        $heavyIds = TradingAccount::query()->orderBy('id')->limit(2)->pluck('id');
        $heavyRows = Position::query()->whereIn('trading_account_id', $heavyIds)->count();
        $this->assertGreaterThan(700, $heavyRows);

        $this->artisan('ledger:verify')->assertSuccessful();

        $this->artisan('positions:seed-history', [
            '--rows' => 2000,
            '--accounts' => 20,
            '--symbols' => 5,
            '--months' => 24,
            '--chunk' => 500,
            '--seed' => 43,
            '--skip-vacuum' => true,
        ])->assertSuccessful();

        $this->assertSame(4000, Position::query()->count());
        $this->assertSame(20, TradingAccount::query()->count());
        $this->artisan('ledger:verify')->assertSuccessful();
        $this->assertSame(
            PositionHistorySeeder::PERF_EMAIL,
            DB::table('users')->where('email', PositionHistorySeeder::PERF_EMAIL)->value('email'),
        );
    }
}
