<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Position;
use App\Models\TradingAccount;
use App\Models\User;
use App\Support\TradeLedgerConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ListPositionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_symbol_filter_returns_open_positions_only_and_paginates(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->create([
            'symbol' => 'EURUSD',
            'volume' => '1.50',
            'open_price' => '1.08432000',
            'comment' => '<img src=x onerror=alert(1)>',
            'opened_at' => '2026-12-01 10:00:00',
        ]);
        Position::factory()->for($account)->create(['symbol' => 'GBPUSD']);
        Position::factory()->for($account)->closed()->create(['symbol' => 'EURUSD']);

        $filtered = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/positions?symbol=EURUSD');

        $filtered->assertOk();
        $filtered->assertJsonCount(1, 'data');
        $filtered->assertJsonPath('data.0.symbol', 'EURUSD');
        $filtered->assertJsonPath('data.0.status', 'open');
        $filtered->assertJsonPath('data.0.side', 'buy');
        $filtered->assertJsonPath('data.0.volume', '1.50');
        $filtered->assertJsonPath('data.0.open_price', '1.08432000');
        $filtered->assertJsonPath('data.0.profit', null);
        $filtered->assertJsonPath('data.0.comment', '<img src=x onerror=alert(1)>');
        $filtered->assertJsonPath('data.0.opened_at', '2026-12-01T10:00:00Z');
        $filtered->assertJsonPath('meta.total', 1);
        $filtered->assertJsonPath('meta.per_page', app(TradeLedgerConfig::class)->positionsPerPage());
        $this->assertIsString($filtered->json('data.0.volume'));

        $paged = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/positions?per_page=1&page=2');

        $paged->assertOk();
        $paged->assertJsonCount(1, 'data');
        $paged->assertJsonPath('data.0.symbol', 'GBPUSD');
        $paged->assertJsonPath('meta.total', 2);
        $paged->assertJsonPath('meta.per_page', 1);
        $paged->assertJsonPath('meta.last_page', 2);
    }

    public function test_invalid_symbol_and_per_page_return_field_details(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;
        $maxPerPage = app(TradeLedgerConfig::class)->positionsMaxPerPage();
        $this->assertSame(100, $maxPerPage);

        $symbol = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/positions?symbol=eurusd');
        $symbol->assertUnprocessable();
        $symbol->assertJsonPath('error.code', 'validation_failed');
        $symbol->assertJsonPath('error.message', 'The given data was invalid.');
        $this->assertIsArray($symbol->json('error.details.symbol'));
        $this->assertNotEmpty($symbol->json('error.details.symbol'));

        $perPage = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/positions?per_page='.($maxPerPage + 1));
        $perPage->assertUnprocessable();
        $this->assertIsArray($perPage->json('error.details.per_page'));
    }

    public function test_invalid_query_on_another_users_account_is_not_found(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = TradingAccount::factory()->for($owner)->create();
        $token = $other->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/accounts/'.$account->id.'/positions?symbol=eurusd')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_another_users_positions_are_not_found(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = TradingAccount::factory()->for($owner)->create();
        Position::factory()->for($account)->create();
        $token = $other->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/positions?symbol=EURUSD');

        $response->assertNotFound();
        $response->assertJsonPath('error.code', 'not_found');
        $this->assertStringNotContainsString('EURUSD', (string) $response->getContent());
    }

    public function test_missing_token_returns_401(): void
    {
        $account = TradingAccount::factory()->create();

        $this->getJson('/api/accounts/'.$account->id.'/positions')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }
}
