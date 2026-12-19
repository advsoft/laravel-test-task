<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Actions\SymbolSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin SymbolSummary
 */
final class SymbolSummaryResource extends JsonResource
{
    /**
     * @return array{
     *     symbol: string,
     *     trade_count: int,
     *     total_volume: string,
     *     realised_profit: string
     * }
     */
    public function toArray(Request $request): array
    {
        $summary = $this->resource;

        if (! $summary instanceof SymbolSummary) {
            throw new LogicException('SymbolSummaryResource expects a symbol summary.');
        }

        return [
            'symbol' => $summary->symbol,
            'trade_count' => $summary->tradeCount,
            'total_volume' => $summary->totalVolume,
            'realised_profit' => $summary->realisedProfit,
        ];
    }
}
