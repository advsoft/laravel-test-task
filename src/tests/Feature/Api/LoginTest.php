<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\TradingAccount;
use App\Support\TradeLedgerConfig;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class LoginTest extends TestCase
{
    use RefreshDatabase;

    private const string CLIENT_IP = '203.0.113.10';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withServerVariables(['REMOTE_ADDR' => self::CLIENT_IP]);
        Cache::flush();
    }

    public function test_seeded_credentials_return_a_bearer_token(): void
    {
        $this->seed();

        $demoUser = DatabaseSeeder::DEMO_USERS[0];
        $login = $demoUser['logins'][0];

        $response = $this->postJson('/api/login', [
            'email' => $demoUser['email'],
            'password' => DatabaseSeeder::DEMO_PASSWORD,
        ]);

        $response->assertOk();
        $response->assertJsonPath('token_type', 'Bearer');
        $token = $response->json('token');
        $this->assertIsString($token);
        $this->assertNotSame('', $token);

        $account = TradingAccount::query()->where('login', $login)->firstOrFail();

        $this->withToken($token)
            ->getJson('/api/accounts/'.$account->id)
            ->assertOk()
            ->assertJsonPath('data.login', $login);
    }

    public function test_wrong_password_and_unknown_email_return_the_same_401(): void
    {
        $this->seed();

        $demoUser = DatabaseSeeder::DEMO_USERS[0];

        $wrongPassword = $this->postJson('/api/login', [
            'email' => $demoUser['email'],
            'password' => 'not-the-password',
        ]);

        $unknownEmail = $this->postJson('/api/login', [
            'email' => 'missing@example.com',
            'password' => DatabaseSeeder::DEMO_PASSWORD,
        ]);

        $wrongPassword->assertUnauthorized();
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $wrongPassword->assertJsonPath('error.code', 'unauthenticated');
        $wrongPassword->assertJsonPath('error.message', 'Unauthenticated.');
        $this->assertArrayNotHasKey('message', $wrongPassword->json());
    }

    public function test_invalid_login_body_returns_validation_failed(): void
    {
        $response = $this->postJson('/api/login', []);

        $response->assertUnprocessable();
        $response->assertJsonPath('error.code', 'validation_failed');
        $response->assertJsonPath('error.message', 'The given data was invalid.');
        $this->assertIsArray($response->json('error.details.email'));
        $this->assertIsArray($response->json('error.details.password'));
    }

    public function test_sixth_attempt_in_a_minute_returns_429(): void
    {
        $attempts = app(TradeLedgerConfig::class)->loginAttemptsPerMinute();
        $this->assertSame(5, $attempts);

        $body = [
            'email' => 'demo2@example.com',
            'password' => 'not-the-password',
        ];

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->postJson('/api/login', $body)->assertUnauthorized();
        }

        $this->postJson('/api/login', $body)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
    }
}
