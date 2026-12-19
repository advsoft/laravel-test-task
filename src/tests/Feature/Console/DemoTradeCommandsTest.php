<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Enums\EventType;
use App\Enums\PositionSide;
use App\Models\Position;
use App\Models\TradingAccount;
use App\Simulation\SymbolCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Junges\Kafka\Contracts\ProducerMessage;
use Junges\Kafka\Facades\Kafka;
use Tests\TestCase;

final class DemoTradeCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_open_publishes_a_valid_position_opened_event_for_the_account(): void
    {
        Kafka::fake();

        $account = TradingAccount::factory()->create(['login' => 5_012_345]);
        $symbol = app(SymbolCatalog::class)->all()[0]->symbol;

        $this->artisan('trades:open', [
            '--account' => (string) $account->id,
            '--comment' => '<img src=x onerror=alert(1)>',
            '--wait' => '0',
        ])
            ->expectsOutputToContain('Published '.EventType::PositionOpened->value)
            ->assertSuccessful();

        Kafka::assertPublishedTimes(1, function (ProducerMessage $message) use ($account, $symbol): bool {
            $body = $message->getBody();
            $this->assertIsString($body);
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame((string) $account->login, $message->getKey());
            $this->assertIsArray($payload);
            $this->assertSame(EventType::PositionOpened->value, $payload['event_type']);
            $this->assertSame($account->login, $payload['login']);
            $this->assertSame($symbol, $payload['symbol']);
            $this->assertSame(PositionSide::Buy->value, $payload['side']);
            $this->assertSame('1.00', $payload['volume']);
            $this->assertIsString($payload['volume']);
            $this->assertIsString($payload['price']);
            $this->assertSame('<img src=x onerror=alert(1)>', $payload['comment']);

            return true;
        });
    }

    public function test_open_rejects_a_float_like_volume(): void
    {
        Kafka::fake();
        TradingAccount::factory()->create();

        $this->artisan('trades:open', [
            '--volume' => '1.001',
            '--wait' => '0',
        ])->assertFailed();

        Kafka::assertNothingPublished();
    }

    public function test_close_publishes_a_close_for_the_newest_open_position(): void
    {
        Kafka::fake();

        $account = TradingAccount::factory()->create();
        $older = Position::factory()->for($account)->create([
            'position_id' => 11,
            'volume' => '1.50',
            'open_price' => '1.08432000',
        ]);
        $newer = Position::factory()->for($account)->create([
            'position_id' => 12,
            'symbol' => 'GBPUSD',
            'side' => PositionSide::Sell,
            'volume' => '2.00',
            'open_price' => '1.27150000',
            'comment' => 'demo close',
        ]);

        $this->artisan('trades:close', [
            '--account' => (string) $account->id,
            '--profit' => '12.5000',
            '--wait' => '0',
        ])
            ->expectsOutputToContain('Published '.EventType::PositionClosed->value)
            ->assertSuccessful();

        Kafka::assertPublishedTimes(1, function (ProducerMessage $message) use ($account, $newer, $older): bool {
            $body = $message->getBody();
            $this->assertIsString($body);
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame((string) $account->login, $message->getKey());
            $this->assertIsArray($payload);
            $this->assertSame(EventType::PositionClosed->value, $payload['event_type']);
            $this->assertSame($newer->position_id, $payload['position_id']);
            $this->assertNotSame($older->position_id, $payload['position_id']);
            $this->assertSame('GBPUSD', $payload['symbol']);
            $this->assertSame(PositionSide::Sell->value, $payload['side']);
            $this->assertSame('2.00', $payload['volume']);
            $this->assertSame('1.27150000', $payload['price']);
            $this->assertSame('12.5000', $payload['profit']);
            $this->assertSame('demo close', $payload['comment']);

            return true;
        });
    }

    public function test_close_fails_when_the_account_has_no_open_positions(): void
    {
        Kafka::fake();
        $account = TradingAccount::factory()->create();
        Position::factory()->for($account)->closed()->create();

        $this->artisan('trades:close', [
            '--account' => (string) $account->id,
            '--wait' => '0',
        ])->assertFailed();

        Kafka::assertNothingPublished();
    }
}
