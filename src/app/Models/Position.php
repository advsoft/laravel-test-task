<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\PositionSide;
use App\Enums\PositionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $trading_account_id
 * @property int $position_id
 * @property string $symbol
 * @property PositionSide $side
 * @property string $volume
 * @property string|null $open_price
 * @property string|null $close_price
 * @property string|null $profit
 * @property PositionStatus $status
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $comment
 * @property string|null $open_event_id
 * @property string|null $close_event_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'trading_account_id',
    'position_id',
    'symbol',
    'side',
    'volume',
    'open_price',
    'close_price',
    'profit',
    'status',
    'opened_at',
    'closed_at',
    'comment',
    'open_event_id',
    'close_event_id',
])]
final class Position extends Model
{
    public const string SYMBOL_PATTERN = '/^[A-Z0-9._]{1,32}$/';

    /** @use HasFactory<PositionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trading_account_id' => 'integer',
            'position_id' => 'integer',
            'side' => PositionSide::class,
            'volume' => DecimalString::class,
            'open_price' => DecimalString::class,
            'close_price' => DecimalString::class,
            'profit' => DecimalString::class,
            'status' => PositionStatus::class,
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<TradingAccount, $this>
     */
    public function tradingAccount(): BelongsTo
    {
        return $this->belongsTo(TradingAccount::class);
    }
}
