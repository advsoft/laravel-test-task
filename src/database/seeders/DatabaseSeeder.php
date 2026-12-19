<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public const string DEMO_PASSWORD = 'password';

    public const string DEMO_CURRENCY = 'USD';

    /**
     * Fixed logins reused by `trades:simulate` (Task 2).
     *
     * @var list<array{email: string, name: string, logins: list<int>}>
     */
    public const array DEMO_USERS = [
        [
            'email' => 'demo1@example.com',
            'name' => 'Demo One',
            'logins' => [5_012_345, 5_012_346, 5_012_347],
        ],
        [
            'email' => 'demo2@example.com',
            'name' => 'Demo Two',
            'logins' => [5_012_348, 5_012_349],
        ],
        [
            'email' => 'demo3@example.com',
            'name' => 'Demo Three',
            'logins' => [5_012_350, 5_012_351, 5_012_352],
        ],
    ];

    public function run(): void
    {
        foreach (self::DEMO_USERS as $demoUser) {
            $user = User::query()->updateOrCreate(
                ['email' => $demoUser['email']],
                [
                    'name' => $demoUser['name'],
                    'password' => self::DEMO_PASSWORD,
                ],
            );

            foreach ($demoUser['logins'] as $login) {
                $user->tradingAccounts()->updateOrCreate(
                    ['login' => $login],
                    ['currency' => self::DEMO_CURRENCY],
                );
            }
        }
    }
}
