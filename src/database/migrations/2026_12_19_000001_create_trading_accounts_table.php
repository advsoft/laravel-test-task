<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trading_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->bigInteger('login')->unique();
            $table->char('currency', 3);
            $table->decimal('balance', 20, 4)->default('0.0000');
            $table->timestampsTz();
        });

        DB::statement(
            "ALTER TABLE trading_accounts ADD CONSTRAINT trading_accounts_currency_check CHECK (currency ~ '^[A-Z]{3}$')",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('trading_accounts');
    }
};
