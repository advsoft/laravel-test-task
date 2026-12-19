<?php

declare(strict_types=1);

use App\Database\QuotedEnumValues;
use App\Enums\PositionSide;
use App\Enums\PositionStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trading_account_id')->index()->constrained()->restrictOnDelete();
            $table->bigInteger('position_id');
            $table->string('symbol', 32);
            $table->string('side', 4);
            $table->decimal('volume', 12, 2);
            $table->decimal('open_price', 20, 8)->nullable();
            $table->decimal('close_price', 20, 8)->nullable();
            $table->decimal('profit', 20, 4)->nullable();
            $table->string('status', 16);
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->text('comment')->nullable();
            $table->uuid('open_event_id')->nullable();
            $table->uuid('close_event_id')->nullable();
            $table->timestampsTz();
            $table->unique(['trading_account_id', 'position_id']);
        });

        DB::statement(sprintf(
            'ALTER TABLE positions ADD CONSTRAINT positions_side_check CHECK (side IN (%s))',
            QuotedEnumValues::list(PositionSide::cases()),
        ));

        DB::statement(sprintf(
            'ALTER TABLE positions ADD CONSTRAINT positions_status_check CHECK (status IN (%s))',
            QuotedEnumValues::list(PositionStatus::cases()),
        ));

        $open = QuotedEnumValues::list([PositionStatus::Open]);

        DB::statement(
            "CREATE INDEX positions_open_symbol_idx ON positions (trading_account_id, symbol) WHERE status = {$open}",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('positions');
    }
};
