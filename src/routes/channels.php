<?php

declare(strict_types=1);

use App\Events\PositionUpdated;
use App\Models\TradingAccount;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel(PositionUpdated::CHANNEL_PREFIX.'{account}', function (User $user, string $account): bool {
    if (preg_match('/^\d+$/', $account) !== 1) {
        return false;
    }

    $tradingAccount = TradingAccount::query()->find((int) $account);

    return $tradingAccount !== null && $user->id === $tradingAccount->user_id;
});
