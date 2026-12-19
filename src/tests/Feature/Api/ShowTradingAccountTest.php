<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class ShowTradingAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_owner_receives_the_balance_as_a_string(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00:00', 'UTC'));

        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create([
            'login' => 5_012_345,
            'currency' => 'USD',
            'balance' => '10250.5000',
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/accounts/'.$account->id);

        $response->assertOk();
        $response->assertExactJson([
            'data' => [
                'id' => $account->id,
                'login' => 5_012_345,
                'currency' => 'USD',
                'balance' => '10250.5000',
                'created_at' => '2026-12-01T10:00:00Z',
            ],
        ]);
        $this->assertIsString($response->json('data.balance'));
    }

    public function test_negative_balance_is_returned_as_a_string(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create(['balance' => '-5.2500']);
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/accounts/'.$account->id)
            ->assertOk()
            ->assertJsonPath('data.balance', '-5.2500');
    }

    public function test_balance_is_not_mass_assignable(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '10.0000']);

        $account->fill(['balance' => '99.0000', 'currency' => 'EUR']);

        $this->assertSame('10.0000', $account->balance);
        $this->assertSame('EUR', $account->currency);
    }

    public function test_another_users_account_matches_an_unknown_account(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = TradingAccount::factory()->for($owner)->create();
        $token = $other->createToken('test')->plainTextToken;

        $foreign = $this->withToken($token)->getJson('/api/accounts/'.$account->id);
        $unknown = $this->withToken($token)->getJson('/api/accounts/999999999');
        $notNumeric = $this->withToken($token)->getJson('/api/accounts/not-an-id');

        $foreign->assertNotFound();
        $foreign->assertJsonPath('error.code', 'not_found');
        $this->assertSame($foreign->json(), $unknown->json());
        $this->assertSame($foreign->json(), $notNumeric->json());

        $body = (string) $foreign->getContent();
        $this->assertStringNotContainsString('TradingAccount', $body);
        $this->assertStringNotContainsString($owner->email, $body);
        $this->assertStringNotContainsString('No query results', $body);
    }

    public function test_missing_and_invalid_tokens_return_401(): void
    {
        $account = TradingAccount::factory()->create();

        $missing = $this->getJson('/api/accounts/'.$account->id);
        $invalid = $this->withToken('not-a-real-token')->getJson('/api/accounts/'.$account->id);

        $missing->assertUnauthorized();
        $missing->assertJsonPath('error.code', 'unauthenticated');
        $this->assertSame($missing->json(), $invalid->json());
        $this->assertArrayNotHasKey('message', $missing->json());
    }
}
