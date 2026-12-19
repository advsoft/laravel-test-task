<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EventType;
use App\Enums\InboxOutcome;
use App\Models\EventInbox;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EventInbox>
 */
final class EventInboxFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Str::uuid()->toString(),
            'event_type' => EventType::PositionOpened,
            'login' => 5_012_345,
            'payload_sha256' => hash('sha256', Str::uuid()->toString()),
            'outcome' => InboxOutcome::Applied,
            'processed_at' => now(),
        ];
    }
}
