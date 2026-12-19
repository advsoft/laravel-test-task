<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Enums\EventType;
use App\Enums\PositionSide;
use App\Ingestion\TradeEventPayload;
use Illuminate\Support\Str;

final class TradeEventFixture
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function opened(
        int $login,
        int $positionId = 99_887_766,
        string $price = '1.08432',
        array $overrides = [],
    ): TradeEventPayload {
        return TradeEventPayload::fromJson(self::json(array_merge([
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::PositionOpened->value,
            'occurred_at' => '2026-11-30T09:15:02.123Z',
            'login' => $login,
            'position_id' => $positionId,
            'symbol' => 'EURUSD',
            'side' => PositionSide::Buy->value,
            'volume' => '1.50',
            'price' => $price,
            'profit' => '0.00',
            'currency' => 'USD',
            'comment' => null,
        ], $overrides)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function closed(
        int $login,
        int $positionId = 99_887_766,
        string $price = '1.08500',
        string $profit = '25.50',
        array $overrides = [],
    ): TradeEventPayload {
        return TradeEventPayload::fromJson(self::json(array_merge([
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::PositionClosed->value,
            'occurred_at' => '2026-11-30T10:15:02.123Z',
            'login' => $login,
            'position_id' => $positionId,
            'symbol' => 'EURUSD',
            'side' => PositionSide::Buy->value,
            'volume' => '1.50',
            'price' => $price,
            'profit' => $profit,
            'currency' => 'USD',
            'comment' => null,
        ], $overrides)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public static function adjusted(
        int $login,
        string $profit = '10.00',
        array $overrides = [],
    ): TradeEventPayload {
        return TradeEventPayload::fromJson(self::json(array_merge([
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::BalanceAdjusted->value,
            'occurred_at' => '2026-11-30T11:15:02.123Z',
            'login' => $login,
            'position_id' => null,
            'symbol' => null,
            'side' => null,
            'volume' => null,
            'price' => null,
            'profit' => $profit,
            'currency' => 'USD',
            'comment' => null,
        ], $overrides)));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function json(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    public static function openedArray(int $login, array $overrides = []): array
    {
        return [
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::PositionOpened->value,
            'occurred_at' => '2026-11-30T09:15:02.123Z',
            'login' => $login,
            'position_id' => 99_887_766,
            'symbol' => 'EURUSD',
            'side' => PositionSide::Buy->value,
            'volume' => '1.50',
            'price' => '1.08432',
            'profit' => '0.00',
            'currency' => 'USD',
            'comment' => null,
            ...$overrides,
        ];
    }
}
