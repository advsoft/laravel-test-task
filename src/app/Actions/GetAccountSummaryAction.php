<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\PositionStatus;
use App\Models\TradingAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GetAccountSummaryAction
{
    /**
     * Aggregate rows are not Position models. The query builder also lets
     * perf:explain-summary reuse this SQL via toSql() and getBindings().
     */
    public function query(TradingAccount $account, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('positions')
            ->select('symbol')
            ->selectRaw('COUNT(*) AS trade_count')
            ->selectRaw('COALESCE(SUM(volume), 0)::numeric(12, 2) AS total_volume')
            ->selectRaw('COALESCE(SUM(profit), 0)::numeric(20, 4) AS realised_profit')
            ->where('trading_account_id', $account->id)
            ->where('status', PositionStatus::Closed->value)
            ->where('closed_at', '>=', $from->utc()->format('Y-m-d H:i:sP'))
            ->where('closed_at', '<', $to->utc()->format('Y-m-d H:i:sP'))
            ->groupBy('symbol')
            ->orderBy('symbol');
    }

    /**
     * @return list<SymbolSummary>
     */
    public function handle(TradingAccount $account, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $summaries = [];

        foreach ($this->query($account, $from, $to)->get() as $row) {
            $summaries[] = SymbolSummary::fromRow($row);
        }

        return $summaries;
    }
}
