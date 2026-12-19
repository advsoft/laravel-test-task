<?php

declare(strict_types=1);

namespace App\Enums;

enum EventType: string
{
    case PositionOpened = 'position.opened';
    case PositionClosed = 'position.closed';
    case BalanceAdjusted = 'balance.adjusted';

    public function isPositionEvent(): bool
    {
        return $this === self::PositionOpened || $this === self::PositionClosed;
    }
}
