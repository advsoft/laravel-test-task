<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ExplainSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_explain_prints_execution_time_for_the_summary_query(): void
    {
        $account = TradingAccount::factory()->create();
        Position::factory()->for($account)->closed()->create([
            'closed_at' => '2026-11-15 12:00:00',
        ]);

        $this->artisan('perf:explain-summary', [
            'account' => (string) $account->id,
            'from' => '2026-11-01',
            'to' => '2026-12-01',
        ])
            ->expectsOutputToContain('Execution Time')
            ->assertSuccessful();
    }

    public function test_invalid_date_fails(): void
    {
        $account = TradingAccount::factory()->create();

        $this->artisan('perf:explain-summary', [
            'account' => (string) $account->id,
            'from' => '2026-11-01T00:00:00Z',
            'to' => '2026-12-01',
        ])->assertFailed();
    }
}
