<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Models\Position;
use InvalidArgumentException;

final class RequestedSymbols
{
    /**
     * @param  list<string>  $symbols
     * @return list<string>
     */
    public static function normalize(array $symbols): array
    {
        $unique = [];

        foreach ($symbols as $symbol) {
            if (preg_match(Position::SYMBOL_PATTERN, $symbol) !== 1) {
                throw new InvalidArgumentException("Symbol [{$symbol}] is invalid.");
            }

            $unique[$symbol] = $symbol;
        }

        $normalized = array_values($unique);
        sort($normalized);

        return $normalized;
    }
}
