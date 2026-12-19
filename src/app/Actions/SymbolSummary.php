<?php

declare(strict_types=1);

namespace App\Actions;

use LogicException;

final readonly class SymbolSummary
{
    public function __construct(
        public string $symbol,
        public int $tradeCount,
        public string $totalVolume,
        public string $realisedProfit,
    ) {}

    public static function fromRow(object $row): self
    {
        return new self(
            self::stringField($row, 'symbol'),
            self::intField($row, 'trade_count'),
            self::stringField($row, 'total_volume'),
            self::stringField($row, 'realised_profit'),
        );
    }

    private static function stringField(object $row, string $field): string
    {
        $value = $row->{$field} ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        if (! is_string($value) || $value === '') {
            throw new LogicException("Summary row [{$field}] must be a string.");
        }

        return $value;
    }

    private static function intField(object $row, string $field): int
    {
        $value = $row->{$field} ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\d+$/', $value) === 1) {
            return (int) $value;
        }

        throw new LogicException("Summary row [{$field}] must be an integer.");
    }
}
