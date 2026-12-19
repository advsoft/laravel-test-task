<?php

declare(strict_types=1);

namespace App\Enums;

enum PositionSide: string
{
    case Buy = 'buy';
    case Sell = 'sell';
}
