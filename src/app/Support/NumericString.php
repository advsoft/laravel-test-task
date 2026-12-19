<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

final class NumericString
{
    /**
     * @return numeric-string
     */
    public static function of(string $value): string
    {
        if (! is_numeric($value)) {
            throw new InvalidArgumentException("Value [{$value}] is not numeric.");
        }

        return $value;
    }
}
