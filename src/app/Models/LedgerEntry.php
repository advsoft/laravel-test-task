<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\DecimalString;
use App\Enums\LedgerEntryType;
use App\Exceptions\LedgerEntryImmutableException;
use Carbon\CarbonImmutable;
use Database\Factories\LedgerEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $trading_account_id
 * @property string $event_id
 * @property LedgerEntryType $type
 * @property string $amount
 * @property string $balance_after
 * @property int|null $position_id
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'trading_account_id',
    'event_id',
    'type',
    'amount',
    'balance_after',
    'position_id',
    'occurred_at',
])]
final class LedgerEntry extends Model
{
    /** @use HasFactory<LedgerEntryFactory> */
    use HasFactory;

    /** Ledger rows are append-only; the table has `created_at` only (no `updated_at`). */
    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        self::updating(static function (): void {
            throw new LedgerEntryImmutableException('Ledger entries cannot be updated.');
        });

        self::deleting(static function (): void {
            throw new LedgerEntryImmutableException('Ledger entries cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'trading_account_id' => 'integer',
            'type' => LedgerEntryType::class,
            'amount' => DecimalString::class,
            'balance_after' => DecimalString::class,
            'position_id' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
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
