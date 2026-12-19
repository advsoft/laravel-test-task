<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PositionStatus;
use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListOpenPositionsAction
{
    /**
     * @return LengthAwarePaginator<int, Position>
     */
    public function handle(TradingAccount $account, ?string $symbol, int $perPage): LengthAwarePaginator
    {
        $positions = $account->positions()
            ->where('status', PositionStatus::Open)
            ->orderBy('id');

        if ($symbol !== null) {
            $positions->where('symbol', $symbol);
        }

        return $positions->paginate($perPage)->withQueryString();
    }
}
