<?php

declare(strict_types=1);

namespace App\Simulation;

use App\Models\TradingAccount;
use InvalidArgumentException;

final class DemoTradeTarget
{
    public function account(?string $accountId, ?string $login): TradingAccount
    {
        $hasAccount = $accountId !== null && $accountId !== '';
        $hasLogin = $login !== null && $login !== '';

        if ($hasAccount && $hasLogin) {
            throw new InvalidArgumentException('Pass either --account or --login, not both.');
        }

        if ($hasAccount) {
            if (preg_match('/^[1-9]\d*$/', $accountId) !== 1) {
                throw new InvalidArgumentException('Option --account must be a positive integer.');
            }

            $account = TradingAccount::query()->find((int) $accountId);

            if ($account === null) {
                throw new InvalidArgumentException("No trading account with id [{$accountId}].");
            }

            return $account;
        }

        if ($hasLogin) {
            if (preg_match('/^[1-9]\d*$/', $login) !== 1) {
                throw new InvalidArgumentException('Option --login must be a positive integer.');
            }

            $account = TradingAccount::query()->where('login', (int) $login)->first();

            if ($account === null) {
                throw new InvalidArgumentException("No trading account with login [{$login}].");
            }

            return $account;
        }

        $account = TradingAccount::query()->orderBy('id')->first();

        if ($account === null) {
            throw new InvalidArgumentException('No trading accounts exist. Seed the database first.');
        }

        return $account;
    }
}
