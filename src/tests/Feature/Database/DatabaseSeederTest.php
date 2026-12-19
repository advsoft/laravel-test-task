<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Models\TradingAccount;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeding_twice_is_idempotent_and_preserves_balance(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(count(DatabaseSeeder::DEMO_USERS), User::query()->count());

        $loginCount = 0;

        foreach (DatabaseSeeder::DEMO_USERS as $demoUser) {
            $loginCount += count($demoUser['logins']);
            $user = User::query()->where('email', $demoUser['email'])->firstOrFail();
            $passwordHash = $user->getAuthPassword();
            $this->assertIsString($passwordHash);
            $this->assertTrue(Hash::check(DatabaseSeeder::DEMO_PASSWORD, $passwordHash));

            $logins = $user->tradingAccounts()
                ->orderBy('login')
                ->pluck('login')
                ->map(fn (mixed $login): int => (int) $login)
                ->all();

            $this->assertSame($demoUser['logins'], $logins);
        }

        $this->assertSame($loginCount, TradingAccount::query()->count());

        $account = TradingAccount::query()->where('login', DatabaseSeeder::DEMO_USERS[0]['logins'][0])->firstOrFail();
        $this->assertSame(DatabaseSeeder::DEMO_CURRENCY, $account->currency);
        $this->assertSame('0.0000', $account->balance);

        $account->forceFill(['balance' => '15.2500'])->save();
        $this->seed();

        $this->assertSame('15.2500', $account->fresh()->balance);
        $this->assertSame($loginCount, TradingAccount::query()->count());
    }
}
