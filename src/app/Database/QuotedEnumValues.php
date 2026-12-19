<?php

declare(strict_types=1);

namespace App\Database;

use BackedEnum;
use InvalidArgumentException;

final class QuotedEnumValues
{
    private const string SAFE_VALUE = '/^[a-z0-9_.]+$/';

    /**
     * @template T of BackedEnum
     *
     * @param  non-empty-list<T>  $cases
     */
    public static function list(array $cases): string
    {
        $quoted = [];

        foreach ($cases as $case) {
            $value = $case->value;

            if (! is_string($value) || preg_match(self::SAFE_VALUE, $value) !== 1) {
                throw new InvalidArgumentException('Enum value cannot be embedded in SQL.');
            }

            $quoted[] = "'".$value."'";
        }

        return implode(', ', $quoted);
    }
}
