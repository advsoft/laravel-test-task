<?php

declare(strict_types=1);

namespace App\Casts;

use BcMath\Number;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Stores money, prices and volumes as exact decimal strings.
 *
 * @implements CastsAttributes<string|null, mixed>
 */
final class DecimalString implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    private const string DECIMAL_PATTERN = '/^-?\d+(\.\d+)?$/';

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw new InvalidArgumentException("Attribute [{$key}] must be read as a decimal string.");
        }

        return $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_float($value)) {
            throw new InvalidArgumentException("Attribute [{$key}] must not be a float.");
        }

        if ($value instanceof Number || is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value) || preg_match(self::DECIMAL_PATTERN, $value) !== 1 || ! is_numeric($value)) {
            throw new InvalidArgumentException("Attribute [{$key}] must be a decimal string.");
        }

        return (string) new Number($value);
    }
}
