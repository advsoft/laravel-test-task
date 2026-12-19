<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Exceptions\LedgerEntryImmutableException;
use App\Models\LedgerEntry;
use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DomainConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_append_only_trigger_and_open_position_index_exist(): void
    {
        $trigger = DB::selectOne("select tgname from pg_trigger where tgname = 'ledger_entries_append_only'");
        $this->assertNotNull($trigger);

        $index = DB::selectOne("select indexdef from pg_indexes where indexname = 'positions_open_symbol_idx'");
        $this->assertIsObject($index);
        $this->assertIsString($index->indexdef);
        $this->assertStringContainsString("(trading_account_id, symbol)", $index->indexdef);
        $this->assertStringContainsString("((status)::text = 'open'::text)", $index->indexdef);

        $summaryIndex = DB::selectOne("select indexdef from pg_indexes where indexname = 'positions_closed_summary_idx'");
        $this->assertIsObject($summaryIndex);
        $this->assertIsString($summaryIndex->indexdef);
        $this->assertStringContainsString('(trading_account_id, closed_at)', $summaryIndex->indexdef);
        $this->assertStringContainsString('INCLUDE (symbol, volume, profit)', $summaryIndex->indexdef);
        $this->assertStringContainsString("((status)::text = 'closed'::text)", $summaryIndex->indexdef);
    }

    public function test_database_rejects_ledger_updates(): void
    {
        $entry = LedgerEntry::factory()->create(['amount' => '10.0000']);

        try {
            DB::transaction(function () use ($entry): void {
                DB::table('ledger_entries')->where('id', $entry->id)->update(['amount' => '11.0000']);
            });
            $this->fail('Expected the append-only trigger to reject the update.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertSame('10.0000', $entry->fresh()->amount);
        LedgerEntry::factory()->for($entry->tradingAccount)->create();
    }

    public function test_database_rejects_ledger_deletes(): void
    {
        $entry = LedgerEntry::factory()->create();

        try {
            DB::transaction(function () use ($entry): void {
                DB::table('ledger_entries')->where('id', $entry->id)->delete();
            });
            $this->fail('Expected the append-only trigger to reject the delete.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertModelExists($entry);
    }

    public function test_model_rejects_ledger_updates_and_deletes(): void
    {
        $entry = LedgerEntry::factory()->create(['amount' => '10.0000']);

        try {
            $entry->amount = '11.0000';
            $entry->save();
            $this->fail('Expected the model to reject updates.');
        } catch (LedgerEntryImmutableException) {
            $entry->refresh();
        }

        $this->assertSame('10.0000', $entry->amount);

        try {
            $entry->delete();
            $this->fail('Expected the model to reject deletes.');
        } catch (LedgerEntryImmutableException) {
            // The row is still there.
        }

        $this->assertModelExists($entry);
    }

    public function test_event_id_is_unique(): void
    {
        $existing = LedgerEntry::factory()->create();

        try {
            DB::transaction(function () use ($existing): void {
                LedgerEntry::factory()->create(['event_id' => $existing->event_id]);
            });
            $this->fail('Expected a duplicate event id to be rejected.');
        } catch (UniqueConstraintViolationException) {
            // The domain backstop held.
        }

        $this->assertSame(1, LedgerEntry::query()->count());
    }

    public function test_position_ticket_is_unique_per_account(): void
    {
        $account = TradingAccount::factory()->create();
        Position::factory()->for($account)->create(['position_id' => 42]);

        try {
            DB::transaction(function () use ($account): void {
                Position::factory()->for($account)->create(['position_id' => 42]);
            });
            $this->fail('Expected a duplicate position ticket to be rejected.');
        } catch (UniqueConstraintViolationException) {
            // One row per ticket.
        }

        $this->assertSame(1, Position::query()->where('trading_account_id', $account->id)->count());
    }
}
