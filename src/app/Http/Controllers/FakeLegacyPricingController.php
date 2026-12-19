<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Pricing\PricingXml;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;

final class FakeLegacyPricingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $symbols = $this->requestedSymbols($request->getContent());

        Log::info('Fake legacy pricing request', [
            'symbols' => $symbols,
        ]);

        $body = file_get_contents(resource_path(PricingXml::SUCCESS_FIXTURE));

        if ($body === false) {
            throw new RuntimeException('Unable to read pricing fixture ['.PricingXml::SUCCESS_FIXTURE.'].');
        }

        return response($body, 200, [
            'Content-Type' => PricingXml::CONTENT_TYPE,
        ]);
    }

    /**
     * @return list<string>
     */
    private function requestedSymbols(string $body): array
    {
        if ($body === '' || preg_match('/<!DOCTYPE/i', $body) === 1) {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument;
        $loaded = $document->loadXML($body, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($loaded === false || $document->doctype !== null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $nodes = $xpath->query(
            '//*[namespace-uri()="'.PricingXml::PRICING_NS.'" and local-name()="Symbol"]',
        );

        if ($nodes === false) {
            return [];
        }

        $symbols = [];

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $symbols[] = trim($node->textContent);
            }
        }

        return $symbols;
    }
}
