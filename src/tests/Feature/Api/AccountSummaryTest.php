<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Position;
use App\Models\TradingAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class AccountSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_summary_returns_per_symbol_aggregates_as_strings(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $otherAccount = TradingAccount::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '1.50',
            'profit' => '25.5000',
            'closed_at' => '2026-11-10 12:00:00',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '2.00',
            'profit' => '-10.2500',
            'closed_at' => '2026-11-20 08:00:00',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'XAUUSD',
            'volume' => '0.50',
            'profit' => '100.0000',
            'closed_at' => '2026-11-15 09:00:00',
        ]);
        Position::factory()->for($otherAccount)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '9.00',
            'profit' => '999.0000',
            'closed_at' => '2026-11-15 09:00:00',
        ]);

        $response = $this->withToken($token)->getJson(
            '/api/accounts/'.$account->id.'/summary?from=2026-11-01&to=2026-12-01',
        );

        $response->assertOk();
        $response->assertExactJson([
            'data' => [
                [
                    'symbol' => 'EURUSD',
                    'trade_count' => 2,
                    'total_volume' => '3.50',
                    'realised_profit' => '15.2500',
                ],
                [
                    'symbol' => 'XAUUSD',
                    'trade_count' => 1,
                    'total_volume' => '0.50',
                    'realised_profit' => '100.0000',
                ],
            ],
            'meta' => [
                'from' => '2026-11-01',
                'to' => '2026-12-01',
            ],
        ]);
        $this->assertIsString($response->json('data.0.total_volume'));
        $this->assertIsString($response->json('data.0.realised_profit'));
        $this->assertIsInt($response->json('data.0.trade_count'));
    }

    public function test_closed_at_from_is_included_and_to_is_excluded(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '1.00',
            'profit' => '10.0000',
            'closed_at' => '2026-11-01 00:00:00',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'GBPUSD',
            'volume' => '1.00',
            'profit' => '20.0000',
            'closed_at' => '2026-12-01 00:00:00',
        ]);

        $response = $this->withToken($token)->getJson(
            '/api/accounts/'.$account->id.'/summary?from=2026-11-01&to=2026-12-01',
        );

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.symbol', 'EURUSD');
        $response->assertJsonPath('data.0.realised_profit', '10.0000');
    }

    public function test_open_positions_are_never_counted(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->create([
            'symbol' => 'EURUSD',
            'volume' => '3.00',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '1.00',
            'profit' => '5.0000',
            'closed_at' => '2026-11-10 12:00:00',
        ]);

        $response = $this->withToken($token)->getJson(
            '/api/accounts/'.$account->id.'/summary?from=2026-11-01&to=2026-12-01',
        );

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.trade_count', 1);
        $response->assertJsonPath('data.0.total_volume', '1.00');
        $response->assertJsonPath('data.0.realised_profit', '5.0000');
    }

    public function test_null_profit_is_summed_as_zero_string(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '1.25',
            'profit' => null,
            'closed_at' => '2026-11-10 12:00:00',
        ]);

        $response = $this->withToken($token)->getJson(
            '/api/accounts/'.$account->id.'/summary?from=2026-11-01&to=2026-12-01',
        );

        $response->assertOk();
        $response->assertJsonPath('data.0.symbol', 'EURUSD');
        $response->assertJsonPath('data.0.trade_count', 1);
        $response->assertJsonPath('data.0.total_volume', '1.25');
        $response->assertJsonPath('data.0.realised_profit', '0.0000');
        $this->assertIsString($response->json('data.0.realised_profit'));
    }

    public function test_another_users_account_is_not_found(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = TradingAccount::factory()->for($owner)->create();
        $token = $other->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/accounts/'.$account->id.'/summary?from=2026-11-01&to=2026-12-01')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_invalid_dates_return_the_error_envelope(): void
    {
        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;
        $url = '/api/accounts/'.$account->id.'/summary';

        $badFormat = $this->withToken($token)->getJson($url.'?from=2026-11-01T00:00:00Z&to=2026-12-01');
        $badFormat->assertUnprocessable();
        $badFormat->assertJsonPath('error.code', 'validation_failed');
        $this->assertIsArray($badFormat->json('error.details.from'));

        $impossible = $this->withToken($token)->getJson($url.'?from=2026-02-31&to=2026-03-01');
        $impossible->assertUnprocessable();
        $impossible->assertJsonPath('error.code', 'validation_failed');
        $this->assertIsArray($impossible->json('error.details.from'));

        $notAfter = $this->withToken($token)->getJson($url.'?from=2026-12-01&to=2026-12-01');
        $notAfter->assertUnprocessable();
        $notAfter->assertJsonPath('error.code', 'validation_failed');
        $this->assertIsArray($notAfter->json('error.details.to'));

        $tooLong = $this->withToken($token)->getJson($url.'?from=2025-01-01&to=2026-01-03');
        $tooLong->assertUnprocessable();
        $this->assertIsArray($tooLong->json('error.details.to'));
    }

    public function test_default_range_is_the_last_thirty_days_and_empty_data_is_an_empty_list(): void
    {
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-19 15:00:00', 'UTC'));

        $user = User::factory()->create();
        $account = TradingAccount::factory()->for($user)->create();
        $token = $user->createToken('test')->plainTextToken;

        Position::factory()->for($account)->closed()->create([
            'symbol' => 'EURUSD',
            'volume' => '1.00',
            'profit' => '1.0000',
            'closed_at' => '2026-11-19 23:59:59',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'GBPUSD',
            'volume' => '1.00',
            'profit' => '2.0000',
            'closed_at' => '2026-11-20 00:00:00',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'USDJPY',
            'volume' => '1.00',
            'profit' => '3.0000',
            'closed_at' => '2026-12-19 23:59:59',
        ]);
        Position::factory()->for($account)->closed()->create([
            'symbol' => 'XAUUSD',
            'volume' => '1.00',
            'profit' => '4.0000',
            'closed_at' => '2026-12-20 00:00:00',
        ]);

        $response = $this->withToken($token)->getJson('/api/accounts/'.$account->id.'/summary');

        $response->assertOk();
        $response->assertJsonPath('meta.from', '2026-11-20');
        $response->assertJsonPath('meta.to', '2026-12-20');
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('data.0.symbol', 'GBPUSD');
        $response->assertJsonPath('data.1.symbol', 'USDJPY');

        $emptyAccount = TradingAccount::factory()->for($user)->create();
        $empty = $this->withToken($token)->getJson('/api/accounts/'.$emptyAccount->id.'/summary');
        $empty->assertOk();
        $empty->assertExactJson([
            'data' => [],
            'meta' => [
                'from' => '2026-11-20',
                'to' => '2026-12-20',
            ],
        ]);
    }

    public function test_missing_token_returns_401(): void
    {
        $account = TradingAccount::factory()->create();

        $this->getJson('/api/accounts/'.$account->id.'/summary')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }
}
