<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LedgerEntryType;
use App\Models\LedgerEntry;
use App\Models\TradingAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LedgerEntry>
 */
final class LedgerEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trading_account_id' => TradingAccount::factory(),
            'event_id' => Str::uuid()->toString(),
            'type' => LedgerEntryType::TradeProfit,
            'amount' => '25.5000',
            'balance_after' => '25.5000',
            'position_id' => null,
            'occurred_at' => now(),
        ];
    }
}
