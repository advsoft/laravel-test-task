<?php

declare(strict_types=1);

use App\Database\QuotedEnumValues;
use App\Enums\EventType;
use App\Enums\InboxOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events_inbox', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->string('event_type', 32);
            $table->bigInteger('login');
            $table->char('payload_sha256', 64);
            $table->string('outcome', 32);
            $table->timestampTz('processed_at');
        });

        DB::statement(sprintf(
            'ALTER TABLE events_inbox ADD CONSTRAINT events_inbox_event_type_check CHECK (event_type IN (%s))',
            QuotedEnumValues::list(EventType::cases()),
        ));

        DB::statement(sprintf(
            'ALTER TABLE events_inbox ADD CONSTRAINT events_inbox_outcome_check CHECK (outcome IN (%s))',
            QuotedEnumValues::list(InboxOutcome::cases()),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('events_inbox');
    }
};
