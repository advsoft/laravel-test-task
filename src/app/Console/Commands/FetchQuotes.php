<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\PricingUnavailableException;
use App\Pricing\PricingClient;
use App\Pricing\Quote;
use App\Pricing\QuoteLookup;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class FetchQuotes extends Command
{
    protected $signature = 'pricing:quotes {symbols* : Symbols to quote, for example EURUSD}';

    protected $description = 'Fetch quotes from the legacy pricing service.';

    public function handle(PricingClient $pricing): int
    {
        $symbols = $this->symbols();

        if ($symbols === []) {
            $this->error('Provide at least one symbol.');

            return self::FAILURE;
        }

        try {
            $lookups = $pricing->lookup($symbols);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (PricingUnavailableException $exception) {
            $this->error($exception->reason()->value.': '.$exception->getMessage());

            return self::FAILURE;
        }

        $rows = [];
        $missing = [];

        foreach ($symbols as $symbol) {
            $lookup = $lookups[$symbol] ?? null;
            $quote = $lookup instanceof QuoteLookup ? $lookup->quote : null;
            $source = $lookup instanceof QuoteLookup ? $lookup->source->value : '-';

            if ($quote instanceof Quote) {
                $rows[] = [
                    $quote->symbol,
                    $quote->bid,
                    $quote->ask,
                    $quote->quotedAt->utc()->format('Y-m-d\TH:i:s\Z'),
                    $source,
                ];

                continue;
            }

            $rows[] = [$symbol, '-', '-', '-', $source];
            $missing[] = $symbol;
        }

        $this->table(['symbol', 'bid', 'ask', 'quoted_at', 'source'], $rows);

        if ($missing !== []) {
            $this->error('No quote returned for: '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function symbols(): array
    {
        $symbols = [];

        foreach ($this->argument('symbols') as $symbol) {
            if ($symbol !== '') {
                $symbols[] = $symbol;
            }
        }

        return $symbols;
    }
}
