<?php

declare(strict_types=1);

namespace App\Performance;

final readonly class HistorySymbol
{
    public function __construct(
        public string $symbol,
        public int $weight,
        public string $basePrice,
        public int $priceScale,
    ) {}
}
