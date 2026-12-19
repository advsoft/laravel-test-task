<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\ProcessingOutcome;

interface AppliesTradeEvents
{
    public function process(TradeEventPayload $event): ProcessingOutcome;
}
