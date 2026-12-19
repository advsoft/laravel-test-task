<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\PositionResource;
use App\Models\Position;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class PositionUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public const string BROADCAST_AS = 'position.updated';

    public const string CHANNEL_PREFIX = 'accounts.';

    public function __construct(public Position $position) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(self::channelName($this->position->trading_account_id));
    }

    public function broadcastAs(): string
    {
        return self::BROADCAST_AS;
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return PositionResource::make($this->position)->resolve();
    }

    public static function channelName(int $accountId): string
    {
        return self::CHANNEL_PREFIX.$accountId;
    }
}
