<?php

declare(strict_types=1);

namespace Tests\Unit\Pricing;

use App\Pricing\Quote;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class QuoteTest extends TestCase
{
    public function test_to_array_round_trips_through_from_array(): void
    {
        $quote = new Quote(
            'EURUSD',
            '1.08430',
            '1.08434',
            CarbonImmutable::parse('2026-11-30T09:15:02Z'),
        );

        $restored = Quote::fromArray($quote->toArray());

        $this->assertSame('EURUSD', $restored->symbol);
        $this->assertSame('1.08430', $restored->bid);
        $this->assertSame('1.08434', $restored->ask);
        $this->assertSame('2026-11-30T09:15:02Z', $restored->quotedAt->utc()->format('Y-m-d\TH:i:s\Z'));
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $fields
     */
    #[DataProvider('invalidQuotes')]
    public function test_invalid_quotes_are_rejected(array $fields): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Quote(
            $fields[0],
            $fields[1],
            $fields[2],
            CarbonImmutable::parse('2026-11-30T09:15:02Z'),
        );
    }

    public function test_missing_timestamp_is_rejected_by_from_array(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quote::fromArray([
            'state' => 'found',
            'symbol' => 'EURUSD',
            'bid' => '1.08430',
            'ask' => '1.08434',
        ]);
    }

    public function test_timestamp_without_timezone_is_rejected_by_from_array(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quote::fromArray([
            'state' => 'found',
            'symbol' => 'EURUSD',
            'bid' => '1.08430',
            'ask' => '1.08434',
            'quoted_at' => '2026-11-30T09:15:02',
        ]);
    }

    /**
     * @return array<string, array{0: array{0: string, 1: string, 2: string}}>
     */
    public static function invalidQuotes(): array
    {
        return [
            'scientific notation' => [['EURUSD', '1e3', '1.08434']],
            'leading space' => [['EURUSD', ' 1.08430', '1.08434']],
            'negative bid' => [['EURUSD', '-1.08430', '1.08434']],
            'zero ask' => [['EURUSD', '1.08430', '0']],
            'bid greater than ask' => [['EURUSD', '1.08440', '1.08434']],
        ];
    }
}
