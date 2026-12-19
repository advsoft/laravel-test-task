<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Enums\QuoteSource;

final readonly class QuoteLookup
{
    public function __construct(
        public ?Quote $quote,
        public QuoteSource $source,
    ) {}
}
