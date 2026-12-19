<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Events\PositionUpdated;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PositionChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_authorize_the_private_account_channel(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-'.PositionUpdated::channelName($account->id),
        ]);

        $response->assertOk();
        $this->assertIsString($response->json('auth'));
        $this->assertNotSame('', $response->json('auth'));
    }

    public function test_another_user_cannot_authorize_the_private_account_channel(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = TradingAccount::factory()->for($owner)->create();
        $token = $other->createToken('test')->plainTextToken;

        $this->withToken($token)->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-'.PositionUpdated::channelName($account->id),
        ])->assertForbidden();
    }

    public function test_missing_token_cannot_authorize_the_private_account_channel(): void
    {
        $account = TradingAccount::factory()->create();

        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-'.PositionUpdated::channelName($account->id),
        ])->assertUnauthorized();
    }
}
