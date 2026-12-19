<?php

declare(strict_types=1);

namespace Tests\Feature\Broadcasting;

use App\Events\PositionUpdated;
use App\Http\Resources\PositionResource;
use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class PositionUpdatedBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_payload_matches_the_position_resource_and_keeps_decimal_strings(): void
    {
        $account = TradingAccount::factory()->create();
        $position = Position::factory()->for($account)->create([
            'volume' => '1.50',
            'open_price' => '1.08432000',
            'comment' => '<img src=x onerror=alert(1)>',
        ]);

        $event = new PositionUpdated($position);
        $payload = $event->broadcastWith();
        $resource = PositionResource::make($position)->resolve(Request::create('/'));

        $this->assertSame($resource, $payload);
        $this->assertSame('1.50', $payload['volume']);
        $this->assertSame('1.08432000', $payload['open_price']);
        $this->assertNull($payload['profit']);
        $this->assertSame('<img src=x onerror=alert(1)>', $payload['comment']);
        $this->assertIsString($payload['volume']);
        $this->assertIsString($payload['open_price']);
        $this->assertSame('position.updated', $event->broadcastAs());
        $this->assertSame('private-accounts.'.$account->id, $event->broadcastOn()->name);
    }
}
