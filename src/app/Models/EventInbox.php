<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EventType;
use App\Enums\InboxOutcome;
use Carbon\CarbonImmutable;
use Database\Factories\EventInboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $event_id
 * @property EventType $event_type
 * @property int $login
 * @property string $payload_sha256
 * @property InboxOutcome $outcome
 * @property CarbonImmutable $processed_at
 */
#[Fillable([
    'event_id',
    'event_type',
    'login',
    'payload_sha256',
    'outcome',
    'processed_at',
])]
final class EventInbox extends Model
{
    /** @use HasFactory<EventInboxFactory> */
    use HasFactory;

    protected $table = 'events_inbox';

    protected $primaryKey = 'event_id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_type' => EventType::class,
            'login' => 'integer',
            'outcome' => InboxOutcome::class,
            'processed_at' => 'immutable_datetime',
        ];
    }
}
