<?php

declare(strict_types=1);

use App\Database\QuotedEnumValues;
use App\Enums\LedgerEntryType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trading_account_id')->index()->constrained()->restrictOnDelete();
            $table->uuid('event_id')->unique();
            $table->string('type', 32);
            $table->decimal('amount', 20, 4);
            $table->decimal('balance_after', 20, 4);
            $table->bigInteger('position_id')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();
        });

        DB::statement(sprintf(
            'ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_type_check CHECK (type IN (%s))',
            QuotedEnumValues::list(LedgerEntryType::cases()),
        ));

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_ledger_entry_mutation()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                RAISE EXCEPTION 'ledger_entries is append-only';
            END;
            $$;

            DROP TRIGGER IF EXISTS ledger_entries_append_only ON ledger_entries;

            CREATE TRIGGER ledger_entries_append_only
            BEFORE UPDATE OR DELETE ON ledger_entries
            FOR EACH ROW
            EXECUTE FUNCTION prevent_ledger_entry_mutation();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_ledger_entry_mutation()');
    }
};
