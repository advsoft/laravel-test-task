<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\QuoteSource;
use Illuminate\Support\Facades\Http;
use Tests\Support\PricingFixture;
use Tests\TestCase;

final class FetchQuotesCommandTest extends TestCase
{
    public function test_success_prints_quotes_and_exits_zero(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $this->artisan('pricing:quotes', ['symbols' => ['EURUSD', 'XAUUSD']])
            ->expectsTable(
                ['symbol', 'bid', 'ask', 'quoted_at', 'source'],
                [
                    ['EURUSD', '1.08430', '1.08434', '2026-11-30T09:15:02Z', QuoteSource::Soap->value],
                    ['XAUUSD', '2651.20', '2651.55', '2026-11-30T09:15:02Z', QuoteSource::Soap->value],
                ],
            )
            ->assertSuccessful();
    }

    public function test_second_call_inside_ttl_prints_cache_source(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $this->artisan('pricing:quotes', ['symbols' => ['EURUSD']])
            ->assertSuccessful();

        $this->artisan('pricing:quotes', ['symbols' => ['EURUSD']])
            ->expectsTable(
                ['symbol', 'bid', 'ask', 'quoted_at', 'source'],
                [
                    ['EURUSD', '1.08430', '1.08434', '2026-11-30T09:15:02Z', QuoteSource::Cache->value],
                ],
            )
            ->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_fault_exits_one_and_shows_the_reason(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::fault(), 500),
        ]);

        $this->artisan('pricing:quotes', ['symbols' => ['EURUSD']])
            ->expectsOutputToContain('fault')
            ->expectsOutputToContain('Pricing engine unavailable')
            ->assertFailed();
    }

    public function test_missing_symbol_exits_one(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $this->artisan('pricing:quotes', ['symbols' => ['GBPUSD']])
            ->expectsTable(
                ['symbol', 'bid', 'ask', 'quoted_at', 'source'],
                [
                    ['GBPUSD', '-', '-', '-', QuoteSource::Soap->value],
                ],
            )
            ->expectsOutputToContain('No quote returned for: GBPUSD.')
            ->assertFailed();
    }
}
