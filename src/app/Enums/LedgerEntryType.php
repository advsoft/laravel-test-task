<?php

declare(strict_types=1);

namespace App\Enums;

enum LedgerEntryType: string
{
    case TradeProfit = 'trade_profit';
    case BalanceAdjustment = 'balance_adjustment';
}
