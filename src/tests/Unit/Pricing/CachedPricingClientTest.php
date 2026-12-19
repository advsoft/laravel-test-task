<?php

declare(strict_types=1);

namespace Tests\Unit\Pricing;

use App\Enums\PricingFailureReason;
use App\Enums\QuoteSource;
use App\Exceptions\PricingUnavailableException;
use App\Pricing\CachedPricingClient;
use App\Pricing\PricingClient;
use App\Pricing\SoapPricingClient;
use App\Support\TradeLedgerConfig;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Mockery;
use RedisException;
use Tests\Support\PricingFixture;
use Tests\TestCase;

final class CachedPricingClientTest extends TestCase
{
    public function test_two_calls_inside_ttl_send_one_http_request(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $client = $this->client();
        $client->getQuotes(['EURUSD']);
        $client->getQuotes(['EURUSD']);

        Http::assertSentCount(1);

        $this->travel(6)->seconds();
        $client->getQuotes(['EURUSD']);

        Http::assertSentCount(2);
    }

    public function test_omitted_symbol_is_cached_as_miss_and_skips_http(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $client = $this->client();
        $first = $client->getQuotes(['GBPUSD']);
        $second = $client->getQuotes(['GBPUSD']);

        $this->assertSame([], $first);
        $this->assertSame([], $second);
        Http::assertSentCount(1);
    }

    public function test_lookup_reports_soap_then_cache_source(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $client = $this->client();
        $first = $client->lookup(['EURUSD']);
        $second = $client->lookup(['EURUSD']);

        $this->assertSame(QuoteSource::Soap, $first['EURUSD']->source);
        $this->assertSame('1.08430', $first['EURUSD']->quote?->bid);
        $this->assertSame(QuoteSource::Cache, $second['EURUSD']->source);
        $this->assertSame('1.08430', $second['EURUSD']->quote?->bid);
        Http::assertSentCount(1);
    }

    public function test_partial_cache_hit_requests_only_missing_symbols(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $client = $this->client();
        $client->getQuotes(['EURUSD']);
        $client->getQuotes(['EURUSD', 'XAUUSD']);

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return str_contains($body, '>XAUUSD</px:Symbol>')
                && ! str_contains($body, '>EURUSD</px:Symbol>');
        });

        $lookups = $client->lookup(['EURUSD', 'XAUUSD']);

        $this->assertSame(QuoteSource::Cache, $lookups['EURUSD']->source);
        $this->assertSame(QuoteSource::Cache, $lookups['XAUUSD']->source);
    }

    public function test_fault_does_not_write_the_cache(): void
    {
        Http::fake([
            'pricing.test/*' => Http::sequence()
                ->push(PricingFixture::fault(), 500)
                ->push(PricingFixture::success(), 200),
        ]);

        $client = $this->client();

        try {
            $client->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::Fault, $exception->reason());
        }

        $quotes = $client->getQuotes(['EURUSD']);

        $this->assertSame('1.08430', $quotes['EURUSD']->bid);
        Http::assertSentCount(2);
    }

    public function test_held_fill_lock_throws_and_sends_no_http(): void
    {
        Http::fake();
        Sleep::fake(syncWithCarbon: true);

        $store = Cache::store('array')->getStore();
        $this->assertInstanceOf(LockProvider::class, $store);
        $lock = $store->lock('pricing:fill:EURUSD', 5);
        $this->assertTrue($lock->get());

        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::LockTimeout, $exception->reason());
        } finally {
            $lock->release();
        }

        Http::assertNothingSent();
    }

    public function test_redis_failure_throws_cache_unavailable_and_sends_no_http(): void
    {
        Http::fake();

        $cache = Mockery::mock(Repository::class);
        $cache->shouldReceive('many')->once()->andThrow(new RedisException('down'));

        $locks = Mockery::mock(LockProvider::class);
        $client = new CachedPricingClient(
            app(SoapPricingClient::class),
            $cache,
            $locks,
            app(TradeLedgerConfig::class),
        );

        try {
            $client->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::CacheUnavailable, $exception->reason());
        }

        Http::assertNothingSent();
    }

    private function client(): PricingClient
    {
        return app(PricingClient::class);
    }
}
