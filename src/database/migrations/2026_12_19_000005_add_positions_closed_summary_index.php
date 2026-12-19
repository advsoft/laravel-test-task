<?php

declare(strict_types=1);

use App\Database\QuotedEnumValues;
use App\Enums\PositionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $closed = QuotedEnumValues::list([PositionStatus::Closed]);

        DB::statement(
            'CREATE INDEX CONCURRENTLY IF NOT EXISTS positions_closed_summary_idx ON positions (trading_account_id, closed_at) INCLUDE (symbol, volume, profit) WHERE status = '.$closed,
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS positions_closed_summary_idx');
    }
};
