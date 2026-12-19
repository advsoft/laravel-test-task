<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Enums\QuoteSource;
use App\Exceptions\PricingUnavailableException;
use App\Support\TradeLedgerConfig;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use XMLWriter;

final class SoapPricingClient implements PricingClient
{
    public function __construct(
        private readonly TradeLedgerConfig $config,
    ) {}

    /**
     * @param  list<string>  $symbols
     * @return array<string, Quote>
     */
    public function getQuotes(array $symbols): array
    {
        $requested = RequestedSymbols::normalize($symbols);

        if ($requested === []) {
            return [];
        }

        try {
            $response = Http::connectTimeout($this->config->pricingConnectTimeoutSeconds())
                ->timeout($this->config->pricingTimeoutSeconds())
                ->withHeaders([
                    'SOAPAction' => '"'.PricingXml::SOAP_ACTION.'"',
                ])
                ->withBody($this->envelope($requested), PricingXml::CONTENT_TYPE)
                ->post($this->config->pricingEndpoint());
        } catch (ConnectionException $exception) {
            throw $this->connectionFailure($exception);
        }

        $body = $response->body();
        $document = $this->parseDocument($body);

        if ($document !== null) {
            $fault = $this->fault($document);

            if ($fault !== null) {
                throw PricingUnavailableException::fault($fault['code'], $fault['string']);
            }
        }

        if (! $response->successful()) {
            throw PricingUnavailableException::transport($response->status());
        }

        if ($document === null) {
            throw PricingUnavailableException::malformed('Pricing response is not valid XML.');
        }

        return $this->quotes($document, $requested);
    }

    /**
     * @param  list<string>  $symbols
     * @return array<string, QuoteLookup>
     */
    public function lookup(array $symbols): array
    {
        $requested = RequestedSymbols::normalize($symbols);

        if ($requested === []) {
            return [];
        }

        $quotes = $this->getQuotes($requested);
        $lookups = [];

        foreach ($requested as $symbol) {
            $lookups[$symbol] = new QuoteLookup(
                $quotes[$symbol] ?? null,
                QuoteSource::Soap,
            );
        }

        return $lookups;
    }

    /**
     * @param  list<string>  $symbols
     */
    private function envelope(array $symbols): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElementNS('soap', 'Envelope', PricingXml::SOAP_ENVELOPE_NS);
        $writer->writeAttributeNS('xmlns', 'px', null, PricingXml::PRICING_NS);
        $writer->startElementNS('soap', 'Body', PricingXml::SOAP_ENVELOPE_NS);
        $writer->startElementNS('px', 'GetQuotes', PricingXml::PRICING_NS);

        foreach ($symbols as $symbol) {
            $writer->startElementNS('px', 'Symbol', PricingXml::PRICING_NS);
            $writer->text($symbol);
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private function parseDocument(string $body): ?DOMDocument
    {
        if ($body === '' || preg_match('/<!DOCTYPE/i', $body) === 1) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false || $document->doctype !== null) {
            return null;
        }

        return $document;
    }

    /**
     * @return array{code: string, string: string}|null
     */
    private function fault(DOMDocument $document): ?array
    {
        $xpath = new DOMXPath($document);
        $faults = $xpath->query(
            '//*[namespace-uri()="'.PricingXml::SOAP_ENVELOPE_NS.'" and local-name()="Fault"]',
        );

        if ($faults === false || $faults->length === 0) {
            return null;
        }

        $fault = $faults->item(0);

        if (! $fault instanceof DOMElement) {
            return ['code' => '', 'string' => 'SOAP Fault'];
        }

        return [
            'code' => $this->unqualifiedChildText($xpath, $fault, 'faultcode'),
            'string' => $this->unqualifiedChildText($xpath, $fault, 'faultstring'),
        ];
    }

    /**
     * @param  list<string>  $requested
     * @return array<string, Quote>
     */
    private function quotes(DOMDocument $document, array $requested): array
    {
        $xpath = new DOMXPath($document);
        $responses = $xpath->query(
            '//*[namespace-uri()="'.PricingXml::PRICING_NS.'" and local-name()="GetQuotesResponse"]',
        );

        if ($responses === false || $responses->length !== 1) {
            throw PricingUnavailableException::malformed('Pricing response is missing GetQuotesResponse.');
        }

        $nodes = $xpath->query(
            '//*[namespace-uri()="'.PricingXml::PRICING_NS.'" and local-name()="Quote"]',
        );

        if ($nodes === false) {
            throw PricingUnavailableException::malformed('Pricing response quotes could not be read.');
        }

        $wanted = array_fill_keys($requested, true);
        $quotes = [];

        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                throw PricingUnavailableException::malformed('Pricing response contains an invalid Quote.');
            }

            $symbol = $this->quoteSymbol($xpath, $node);

            if ($symbol === null || ! isset($wanted[$symbol])) {
                continue;
            }

            try {
                $quote = Quote::fromXml($xpath, $node);
            } catch (InvalidArgumentException $exception) {
                throw PricingUnavailableException::malformed($exception->getMessage());
            }

            $quotes[$quote->symbol] = $quote;
        }

        return $quotes;
    }

    private function quoteSymbol(DOMXPath $xpath, DOMElement $quote): ?string
    {
        $nodes = $xpath->query(
            './*[namespace-uri()="'.PricingXml::PRICING_NS.'" and local-name()="Symbol"]',
            $quote,
        );

        if ($nodes === false || $nodes->length !== 1) {
            return null;
        }

        $node = $nodes->item(0);

        if (! $node instanceof DOMElement) {
            return null;
        }

        $symbol = trim($node->textContent);

        return $symbol === '' ? null : $symbol;
    }

    private function connectionFailure(ConnectionException $exception): PricingUnavailableException
    {
        if ($this->isTimeout($exception)) {
            return PricingUnavailableException::timeout($exception);
        }

        return PricingUnavailableException::connection($exception);
    }

    private function isTimeout(ConnectionException $exception): bool
    {
        $message = $exception->getMessage();

        return stripos($message, 'timed out') !== false || str_contains($message, 'cURL error 28');
    }

    private function unqualifiedChildText(DOMXPath $xpath, DOMElement $parent, string $localName): string
    {
        $nodes = $xpath->query(
            './*[namespace-uri()="" and local-name()="'.$localName.'"]',
            $parent,
        );

        if ($nodes === false || $nodes->length === 0) {
            return '';
        }

        $node = $nodes->item(0);

        return $node instanceof DOMElement ? trim($node->textContent) : '';
    }
}
