<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Position;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin Position
 */
final class PositionResource extends JsonResource
{
    /**
     * @return array{
     *     id: int,
     *     position_id: int,
     *     symbol: string,
     *     side: string,
     *     volume: string,
     *     open_price: string|null,
     *     close_price: string|null,
     *     profit: string|null,
     *     status: string,
     *     opened_at: string|null,
     *     closed_at: string|null,
     *     comment: string|null
     * }
     */
    public function toArray(Request $request): array
    {
        $position = $this->resource;

        if (! $position instanceof Position) {
            throw new LogicException('PositionResource expects a position.');
        }

        return [
            'id' => $position->id,
            'position_id' => $position->position_id,
            'symbol' => $position->symbol,
            'side' => $position->side->value,
            'volume' => $position->volume,
            'open_price' => $position->open_price,
            'close_price' => $position->close_price,
            'profit' => $position->profit,
            'status' => $position->status->value,
            'opened_at' => $this->timestamp($position->opened_at),
            'closed_at' => $this->timestamp($position->closed_at),
            'comment' => $position->comment,
        ];
    }

    private function timestamp(?CarbonInterface $value): ?string
    {
        return $value?->toIso8601ZuluString();
    }
}
