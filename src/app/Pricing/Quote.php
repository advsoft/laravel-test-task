<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Enums\CachedQuoteState;
use App\Models\Position;
use App\Support\DecimalPattern;
use App\Support\NumericString;
use BcMath\Number;
use Carbon\CarbonImmutable;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;

final readonly class Quote
{
    public function __construct(
        public string $symbol,
        public string $bid,
        public string $ask,
        public CarbonImmutable $quotedAt,
    ) {
        self::assertSymbol($symbol);
        self::assertPrice($bid, 'bid');
        self::assertPrice($ask, 'ask');

        if ((new Number(NumericString::of($bid)))->compare(NumericString::of($ask)) > 0) {
            throw new InvalidArgumentException('Quote bid must not be greater than ask.');
        }
    }

    public static function fromXml(DOMXPath $xpath, DOMElement $quote): self
    {
        $symbol = self::childText($xpath, $quote, 'Symbol');
        $bid = self::childText($xpath, $quote, 'Bid');
        $ask = self::childText($xpath, $quote, 'Ask');
        $timestamp = self::childText($xpath, $quote, 'Timestamp');

        return new self($symbol, $bid, $ask, self::parseTimestamp($timestamp));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $state = $payload['state'] ?? null;
        $symbol = $payload['symbol'] ?? null;
        $bid = $payload['bid'] ?? null;
        $ask = $payload['ask'] ?? null;
        $quotedAt = $payload['quoted_at'] ?? null;

        if ($state !== CachedQuoteState::Found->value) {
            throw new InvalidArgumentException('Cached quote state must be found.');
        }

        if (! is_string($symbol) || ! is_string($bid) || ! is_string($ask) || ! is_string($quotedAt)) {
            throw new InvalidArgumentException('Cached quote fields must be strings.');
        }

        return new self($symbol, $bid, $ask, self::parseTimestamp($quotedAt));
    }

    /**
     * @return array{state: string, symbol: string, bid: string, ask: string, quoted_at: string}
     */
    public function toArray(): array
    {
        return [
            'state' => CachedQuoteState::Found->value,
            'symbol' => $this->symbol,
            'bid' => $this->bid,
            'ask' => $this->ask,
            'quoted_at' => $this->quotedAt->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    private static function childText(DOMXPath $xpath, DOMElement $quote, string $localName): string
    {
        $nodes = $xpath->query(
            './*[namespace-uri()="'.PricingXml::PRICING_NS.'" and local-name()="'.$localName.'"]',
            $quote,
        );

        if ($nodes === false || $nodes->length !== 1) {
            throw new InvalidArgumentException("Quote is missing [{$localName}].");
        }

        $node = $nodes->item(0);

        if (! $node instanceof DOMElement) {
            throw new InvalidArgumentException("Quote [{$localName}] is not an element.");
        }

        return trim($node->textContent);
    }

    private static function parseTimestamp(string $value): CarbonImmutable
    {
        if ($value === '' || preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value) !== 1) {
            throw new InvalidArgumentException('Quote timestamp must be an ISO 8601 timestamp with timezone.');
        }

        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException(
                'Quote timestamp must be an ISO 8601 timestamp with timezone.',
                0,
                $exception,
            );
        }
    }

    private static function assertSymbol(string $symbol): void
    {
        if (preg_match(Position::SYMBOL_PATTERN, $symbol) !== 1) {
            throw new InvalidArgumentException("Quote symbol [{$symbol}] is invalid.");
        }
    }

    private static function assertPrice(string $value, string $field): void
    {
        if (preg_match(DecimalPattern::PRICE, $value) !== 1) {
            throw new InvalidArgumentException("Quote {$field} is not a valid decimal string.");
        }

        if ((new Number(NumericString::of($value)))->compare(0) <= 0) {
            throw new InvalidArgumentException("Quote {$field} must be greater than 0.");
        }
    }
}
