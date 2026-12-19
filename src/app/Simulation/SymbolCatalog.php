<?php

declare(strict_types=1);

namespace App\Simulation;

final class SymbolCatalog
{
    /**
     * @return list<SymbolSpec>
     */
    public function all(): array
    {
        return [
            new SymbolSpec('EURUSD', '1.08432', '100000', 'USD', 5),
            new SymbolSpec('GBPUSD', '1.27150', '100000', 'USD', 5),
            new SymbolSpec('USDJPY', '150.250', '100000', 'JPY', 3),
            new SymbolSpec('XAUUSD', '2650.40', '100', 'USD', 2),
            new SymbolSpec('US500', '6000.25', '1', 'USD', 2),
        ];
    }
}
