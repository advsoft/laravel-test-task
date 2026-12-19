<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Enums\CachedQuoteState;
use App\Enums\QuoteSource;
use App\Exceptions\PricingUnavailableException;
use App\Support\TradeLedgerConfig;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository;
use InvalidArgumentException;
use RedisException;

final class CachedPricingClient implements PricingClient
{
    private const string QUOTE_KEY_PREFIX = 'pricing:quote:';

    private const string FILL_LOCK_PREFIX = 'pricing:fill:';

    public function __construct(
        private readonly PricingClient $inner,
        private readonly Repository $cache,
        private readonly LockProvider $locks,
        private readonly TradeLedgerConfig $config,
    ) {}

    /**
     * @param  list<string>  $symbols
     * @return array<string, Quote>
     */
    public function getQuotes(array $symbols): array
    {
        $quotes = [];

        foreach ($this->lookup($symbols) as $symbol => $lookup) {
            if ($lookup->quote instanceof Quote) {
                $quotes[$symbol] = $lookup->quote;
            }
        }

        return $quotes;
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

        // Read Redis first. A full hit returns without taking fill locks or calling SOAP.
        $cached = $this->readCache($requested);
        $fromSoap = [];
        // First miss check: symbols with no usable cache entry. These are the ones that need a fill.
        $missing = $this->missingSymbols($requested, $cached);

        if ($missing !== []) {
            // One filler per missing symbol. Waiters block here instead of stampeding SOAP.
            // acquireLocks() releases any locks it already took if it throws.
            $locks = $this->acquireLocks($missing);

            try {
                $cached = array_merge($cached, $this->readCache($missing));
                // Second miss check: another caller may have filled the cache while this one waited.
                $missing = $this->missingSymbols($requested, $cached);

                if ($missing !== []) {
                    $fetched = $this->inner->getQuotes($missing);
                    $this->writeCache($missing, $fetched);
                    $cached = array_merge($cached, $this->readCache($missing));

                    foreach ($missing as $symbol) {
                        $fromSoap[$symbol] = true;
                    }
                }
            } finally {
                $this->releaseLocks($locks);
            }
        }

        $quotes = $this->foundQuotes($requested, $cached);
        $lookups = [];

        foreach ($requested as $symbol) {
            $lookups[$symbol] = new QuoteLookup(
                $quotes[$symbol] ?? null,
                isset($fromSoap[$symbol]) ? QuoteSource::Soap : QuoteSource::Cache,
            );
        }

        return $lookups;
    }

    /**
     * @param  list<string>  $symbols
     * @return array<string, mixed>
     */
    private function readCache(array $symbols): array
    {
        try {
            $values = $this->cache->many($this->quoteKeys($symbols));
        } catch (RedisException $exception) {
            throw PricingUnavailableException::cacheUnavailable($exception);
        }

        $bySymbol = [];

        foreach ($symbols as $symbol) {
            $bySymbol[$symbol] = $values[$this->quoteKey($symbol)] ?? null;
        }

        return $bySymbol;
    }

    /**
     * @param  list<string>  $symbols
     * @param  array<string, mixed>  $cached
     * @return list<string>
     */
    private function missingSymbols(array $symbols, array $cached): array
    {
        $missing = [];

        foreach ($symbols as $symbol) {
            if ($this->cachedState($cached[$symbol] ?? null) === null) {
                $missing[] = $symbol;
            }
        }

        return $missing;
    }

    /**
     * @param  list<string>  $symbols
     * @return list<Lock>
     */
    private function acquireLocks(array $symbols): array
    {
        $locks = [];
        $ttl = $this->config->pricingLockTtlSeconds();
        $wait = $this->config->pricingLockWaitSeconds();

        try {
            foreach ($symbols as $symbol) {
                $lock = $this->locks->lock($this->fillLockKey($symbol), $ttl);
                $lock->block($wait);
                $locks[] = $lock;
            }
        } catch (LockTimeoutException $exception) {
            $this->releaseLocks($locks);

            throw PricingUnavailableException::lockTimeout($exception);
        } catch (RedisException $exception) {
            $this->releaseLocks($locks);

            throw PricingUnavailableException::cacheUnavailable($exception);
        }

        return $locks;
    }

    /**
     * @param  list<Lock>  $locks
     */
    private function releaseLocks(array $locks): void
    {
        foreach (array_reverse($locks) as $lock) {
            try {
                $lock->release();
            } catch (RedisException) {
                // The fill already finished or failed; a stuck lock expires with its TTL.
            }
        }
    }

    /**
     * @param  list<string>  $symbols
     * @param  array<string, Quote>  $fetched
     */
    private function writeCache(array $symbols, array $fetched): void
    {
        $values = [];

        foreach ($symbols as $symbol) {
            $quote = $fetched[$symbol] ?? null;
            $values[$this->quoteKey($symbol)] = $quote instanceof Quote
                ? $quote->toArray()
                : [
                    'state' => CachedQuoteState::Missing->value,
                    'symbol' => $symbol,
                ];
        }

        try {
            $this->cache->putMany($values, $this->config->pricingCacheTtlSeconds());
        } catch (RedisException $exception) {
            throw PricingUnavailableException::cacheUnavailable($exception);
        }
    }

    /**
     * @param  list<string>  $symbols
     * @param  array<string, mixed>  $cached
     * @return array<string, Quote>
     */
    private function foundQuotes(array $symbols, array $cached): array
    {
        $quotes = [];

        foreach ($symbols as $symbol) {
            $payload = $cached[$symbol] ?? null;

            if ($this->cachedState($payload) !== CachedQuoteState::Found) {
                continue;
            }

            if (! is_array($payload)) {
                continue;
            }

            try {
                $quotes[$symbol] = Quote::fromArray($payload);
            } catch (InvalidArgumentException) {
                continue;
            }
        }

        return $quotes;
    }

    private function cachedState(mixed $payload): ?CachedQuoteState
    {
        if (! is_array($payload)) {
            return null;
        }

        $state = $payload['state'] ?? null;

        if (! is_string($state)) {
            return null;
        }

        return CachedQuoteState::tryFrom($state);
    }

    /**
     * @param  list<string>  $symbols
     * @return list<string>
     */
    private function quoteKeys(array $symbols): array
    {
        return array_map($this->quoteKey(...), $symbols);
    }

    private function quoteKey(string $symbol): string
    {
        return self::QUOTE_KEY_PREFIX.$symbol;
    }

    private function fillLockKey(string $symbol): string
    {
        return self::FILL_LOCK_PREFIX.$symbol;
    }
}
