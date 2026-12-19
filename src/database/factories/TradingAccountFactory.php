<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TradingAccount>
 */
final class TradingAccountFactory extends Factory
{
    protected static int $login = 7_000_000;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'login' => self::$login++,
            'currency' => 'USD',
            'balance' => '0.0000',
        ];
    }
}
