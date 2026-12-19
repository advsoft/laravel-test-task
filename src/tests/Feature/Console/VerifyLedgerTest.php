<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\LedgerEntry;
use App\Models\TradingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class VerifyLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_zero_balance_with_no_ledger_entries_succeeds(): void
    {
        TradingAccount::factory()->create(['balance' => '0.0000']);

        $this->artisan('ledger:verify')->assertSuccessful();
    }

    public function test_matching_balances_exit_successfully(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '25.5000']);
        LedgerEntry::factory()->for($account)->create([
            'amount' => '25.5000',
            'balance_after' => '25.5000',
        ]);

        $this->artisan('ledger:verify')->assertSuccessful();
    }

    public function test_mismatched_balance_exits_with_failure(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '0.0000']);
        LedgerEntry::factory()->for($account)->create([
            'amount' => '25.5000',
            'balance_after' => '25.5000',
        ]);

        DB::table('trading_accounts')->where('id', $account->id)->update(['balance' => '1.0000']);

        $this->artisan('ledger:verify')->assertFailed();
    }
}
