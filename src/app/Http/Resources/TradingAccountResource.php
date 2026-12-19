<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TradingAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin TradingAccount
 */
final class TradingAccountResource extends JsonResource
{
    /**
     * @return array{id: int, login: int, currency: string, balance: string, created_at: string}
     */
    public function toArray(Request $request): array
    {
        $account = $this->resource;

        if (! $account instanceof TradingAccount) {
            throw new LogicException('TradingAccountResource expects a trading account.');
        }

        return [
            'id' => $account->id,
            'login' => $account->login,
            'currency' => $account->currency,
            'balance' => $account->balance,
            'created_at' => $account->created_at->toIso8601ZuluString(),
        ];
    }
}
