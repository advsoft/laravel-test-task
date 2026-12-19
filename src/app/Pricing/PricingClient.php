<?php

declare(strict_types=1);

namespace App\Pricing;

interface PricingClient
{
    /**
     * @param  list<string>  $symbols
     * @return array<string, Quote> keyed by symbol
     */
    public function getQuotes(array $symbols): array;

    /**
     * @param  list<string>  $symbols
     * @return array<string, QuoteLookup> keyed by symbol
     */
    public function lookup(array $symbols): array;
}
