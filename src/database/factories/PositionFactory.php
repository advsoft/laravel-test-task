<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PositionSide;
use App\Enums\PositionStatus;
use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Position>
 */
final class PositionFactory extends Factory
{
    protected static int $positionId = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'trading_account_id' => TradingAccount::factory(),
            'position_id' => self::$positionId++,
            'symbol' => 'EURUSD',
            'side' => PositionSide::Buy,
            'volume' => '1.00',
            'open_price' => '1.08432000',
            'close_price' => null,
            'profit' => null,
            'status' => PositionStatus::Open,
            'opened_at' => now(),
            'closed_at' => null,
            'comment' => null,
            'open_event_id' => Str::uuid()->toString(),
            'close_event_id' => null,
        ];
    }

    public function open(): static
    {
        return $this->state(fn (): array => [
            'status' => PositionStatus::Open,
            'close_price' => null,
            'profit' => null,
            'closed_at' => null,
            'close_event_id' => null,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => PositionStatus::Closed,
            'close_price' => '1.08500000',
            'profit' => '25.5000',
            'closed_at' => now(),
            'close_event_id' => Str::uuid()->toString(),
        ]);
    }
}
