<?php

declare(strict_types=1);

namespace App\Simulation;

final readonly class SymbolSpec
{
    public function __construct(
        public string $symbol,
        public string $startPrice,
        public string $contractSize,
        public string $quoteCurrency,
        public int $priceScale,
    ) {}
}
