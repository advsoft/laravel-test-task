<?php

declare(strict_types=1);

namespace App\Providers;

use App\Database\PostgresConnection;
use App\Database\PostgresConnector;
use App\Ingestion\AppliesTradeEvents;
use App\Ingestion\DatabaseCircuitBreaker;
use App\Ingestion\PublishesRetries;
use App\Ingestion\RetryPublisher;
use App\Ingestion\RetryWaiter;
use App\Ingestion\TradeEventProcessor;
use App\Ingestion\UsleepRetryWaiter;
use App\Pricing\CachedPricingClient;
use App\Pricing\PricingClient;
use App\Pricing\SoapPricingClient;
use App\Support\ApiErrorOpenApi;
use App\Support\TradeLedgerConfig;
use Dedoc\Scramble\Configuration\DocumentTransformers;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use RuntimeException;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AppliesTradeEvents::class, TradeEventProcessor::class);
        $this->app->bind(PublishesRetries::class, RetryPublisher::class);
        $this->app->bind(RetryWaiter::class, UsleepRetryWaiter::class);
        $this->app->bind('db.connector.pgsql', PostgresConnector::class);
        Connection::resolverFor('pgsql', static function (mixed $connection, string $database, string $prefix, array $config): PostgresConnection {
            return new PostgresConnection($connection, $database, $prefix, $config);
        });
        $this->app->singleton(DatabaseCircuitBreaker::class);
        $this->app->bind(PricingClient::class, function (Application $app): PricingClient {
            $config = $app->make(TradeLedgerConfig::class);
            $repository = Cache::store($config->pricingCacheStore());
            $store = $repository->getStore();

            if (! $store instanceof LockProvider) {
                throw new RuntimeException('Pricing cache store must support locks.');
            }

            return new CachedPricingClient(
                $app->make(SoapPricingClient::class),
                $repository,
                $store,
                $config,
            );
        });
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');
            $emailKey = is_string($email) ? Str::lower($email) : '';
            $attempts = app(TradeLedgerConfig::class)->loginAttemptsPerMinute();

            return Limit::perMinute($attempts)->by($emailKey.'|'.$request->ip());
        });

        Scramble::configure()->withDocumentTransformers(
            static function (DocumentTransformers $transformers): void {
                $transformers->prepend(ApiErrorOpenApi::class);
            },
        );
    }
}
