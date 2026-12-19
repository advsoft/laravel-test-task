<?php

declare(strict_types=1);

namespace Tests\Unit\Pricing;

use App\Enums\PricingFailureReason;
use App\Exceptions\PricingUnavailableException;
use App\Pricing\PricingXml;
use App\Pricing\SoapPricingClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\Support\PricingFixture;
use Tests\TestCase;

final class SoapPricingClientTest extends TestCase
{
    public function test_success_fixture_maps_to_quotes_with_exact_price_strings(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200, [
                'Content-Type' => PricingXml::CONTENT_TYPE,
            ]),
        ]);

        $quotes = $this->client()->getQuotes(['EURUSD', 'XAUUSD']);

        $this->assertSame(['EURUSD', 'XAUUSD'], array_keys($quotes));
        $this->assertSame('1.08430', $quotes['EURUSD']->bid);
        $this->assertSame('1.08434', $quotes['EURUSD']->ask);
        $this->assertSame('2651.20', $quotes['XAUUSD']->bid);
        $this->assertSame('2651.55', $quotes['XAUUSD']->ask);
        $this->assertSame('2026-11-30T09:15:02Z', $quotes['EURUSD']->quotedAt->utc()->format('Y-m-d\TH:i:s\Z'));
    }

    public function test_request_body_and_soap_action_header_are_sent(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $this->client()->getQuotes(['XAUUSD', 'EURUSD']);

        Http::assertSent(function (Request $request): bool {
            $body = $request->body();

            return $request->url() === 'http://pricing.test/soap'
                && $request->hasHeader('SOAPAction', '"'.PricingXml::SOAP_ACTION.'"')
                && str_contains($body, 'GetQuotes')
                && str_contains($body, '>EURUSD</px:Symbol>')
                && str_contains($body, '>XAUUSD</px:Symbol>')
                && str_contains($body, PricingXml::PRICING_NS);
        });
    }

    public function test_fault_on_http_200_throws_fault_reason(): void
    {
        $this->assertFault(200);
    }

    public function test_fault_on_http_500_throws_fault_reason(): void
    {
        $this->assertFault(500);
    }

    public function test_connection_exception_throws_timeout(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('timed out');
        });

        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::Timeout, $exception->reason());
        }
    }

    public function test_connection_refused_throws_connection_reason(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Connection refused');
        });

        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::Connection, $exception->reason());
        }
    }

    public function test_http_502_with_empty_body_throws_transport(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response('', 502),
        ]);

        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::Transport, $exception->reason());
        }
    }

    public function test_broken_xml_throws_malformed_response(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response('<not-xml', 200),
        ]);

        $this->assertMalformed();
    }

    public function test_doctype_payload_throws_malformed_response(): void
    {
        $payload = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe "x">]><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body/></soap:Envelope>';

        Http::fake([
            'pricing.test/*' => Http::response($payload, 200),
        ]);

        $this->assertMalformed();
    }

    public function test_unrequested_symbol_is_ignored(): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::success(), 200),
        ]);

        $quotes = $this->client()->getQuotes(['EURUSD']);

        $this->assertSame(['EURUSD'], array_keys($quotes));
        $this->assertArrayNotHasKey('XAUUSD', $quotes);
    }

    public function test_malformed_unrequested_quote_is_ignored(): void
    {
        $body = str_replace(
            '</px:GetQuotesResponse>',
            <<<'XML'
      <px:Quote>
        <px:Symbol>GBPUSD</px:Symbol>
        <px:Bid>1e3</px:Bid>
        <px:Ask>1.25010</px:Ask>
        <px:Timestamp>2026-11-30T09:15:02Z</px:Timestamp>
      </px:Quote>
    </px:GetQuotesResponse>
XML,
            PricingFixture::success(),
        );

        Http::fake([
            'pricing.test/*' => Http::response($body, 200),
        ]);

        $quotes = $this->client()->getQuotes(['EURUSD']);

        $this->assertSame(['EURUSD'], array_keys($quotes));
        $this->assertSame('1.08430', $quotes['EURUSD']->bid);
        $this->assertArrayNotHasKey('GBPUSD', $quotes);
    }

    public function test_empty_list_sends_no_http(): void
    {
        Http::fake();

        $this->assertSame([], $this->client()->getQuotes([]));
        Http::assertNothingSent();
    }

    public function test_invalid_symbol_throws_before_http(): void
    {
        Http::fake();

        try {
            $this->client()->getQuotes(['eurusd']);
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    private function client(): SoapPricingClient
    {
        return app(SoapPricingClient::class);
    }

    private function assertFault(int $status): void
    {
        Http::fake([
            'pricing.test/*' => Http::response(PricingFixture::fault(), $status, [
                'Content-Type' => PricingXml::CONTENT_TYPE,
            ]),
        ]);

        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::Fault, $exception->reason());
            $this->assertStringContainsString('Pricing engine unavailable', $exception->getMessage());
        }
    }

    private function assertMalformed(): void
    {
        try {
            $this->client()->getQuotes(['EURUSD']);
            $this->fail('Expected PricingUnavailableException.');
        } catch (PricingUnavailableException $exception) {
            $this->assertSame(PricingFailureReason::MalformedResponse, $exception->reason());
        }
    }
}
