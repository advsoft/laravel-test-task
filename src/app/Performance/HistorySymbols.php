<?php

declare(strict_types=1);

namespace App\Performance;

use App\Simulation\SymbolCatalog;
use InvalidArgumentException;

final class HistorySymbols
{
    public function __construct(
        private SymbolCatalog $catalog,
    ) {}

    /**
     * @return list<HistorySymbol>
     */
    public function take(int $count): array
    {
        $all = $this->all();

        if ($count < 1 || $count > count($all)) {
            throw new InvalidArgumentException('Symbol count must be between 1 and '.count($all).'.');
        }

        return array_slice($all, 0, $count);
    }

    /**
     * @return list<HistorySymbol>
     */
    public function all(): array
    {
        $weights = [
            'EURUSD' => 20,
            'GBPUSD' => 8,
            'USDJPY' => 8,
            'XAUUSD' => 15,
            'US500' => 6,
        ];

        $symbols = [];

        foreach ($this->catalog->all() as $spec) {
            $symbols[] = new HistorySymbol(
                $spec->symbol,
                $weights[$spec->symbol] ?? 4,
                $spec->startPrice,
                $spec->priceScale,
            );
        }

        foreach ($this->extra() as $symbol) {
            $symbols[] = $symbol;
        }

        return $symbols;
    }

    /**
     * @return list<HistorySymbol>
     */
    private function extra(): array
    {
        return [
            new HistorySymbol('AUDUSD', 4, '0.65210', 5),
            new HistorySymbol('USDCAD', 4, '1.36120', 5),
            new HistorySymbol('USDCHF', 4, '0.88140', 5),
            new HistorySymbol('NZDUSD', 3, '0.59120', 5),
            new HistorySymbol('EURGBP', 3, '0.85230', 5),
            new HistorySymbol('EURJPY', 4, '162.840', 3),
            new HistorySymbol('GBPJPY', 3, '191.120', 3),
            new HistorySymbol('XAGUSD', 4, '30.450', 3),
            new HistorySymbol('BTCUSD', 5, '96500.00', 2),
            new HistorySymbol('ETHUSD', 4, '3450.00', 2),
            new HistorySymbol('US30', 3, '42500.00', 2),
            new HistorySymbol('NAS100', 4, '20100.50', 2),
            new HistorySymbol('GER40', 3, '19200.00', 2),
            new HistorySymbol('UK100', 2, '8150.00', 2),
            new HistorySymbol('FRA40', 2, '7450.00', 2),
            new HistorySymbol('JPN225', 2, '38500.00', 2),
            new HistorySymbol('AUS200', 2, '8150.00', 2),
            new HistorySymbol('USOIL', 3, '71.250', 3),
            new HistorySymbol('UKOIL', 2, '75.100', 3),
            new HistorySymbol('XPTUSD', 2, '980.50', 2),
            new HistorySymbol('EURCHF', 2, '0.94120', 5),
            new HistorySymbol('AUDJPY', 2, '97.850', 3),
            new HistorySymbol('CADJPY', 2, '110.420', 3),
            new HistorySymbol('CHFJPY', 2, '170.330', 3),
            new HistorySymbol('NZDJPY', 2, '88.760', 3),
        ];
    }
}
