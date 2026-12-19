<?php

declare(strict_types=1);

namespace App\Providers;

use App\Database\PostgresConnector;
use App\Ingestion\AppliesTradeEvents;
use App\Ingestion\DatabaseCircuitBreaker;
use App\Ingestion\PublishesRetries;
use App\Ingestion\RetryPublisher;
use App\Ingestion\TradeEventProcessor;
use App\Support\ApiErrorOpenApi;
use App\Support\TradeLedgerConfig;
use Dedoc\Scramble\Configuration\DocumentTransformers;
use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AppliesTradeEvents::class, TradeEventProcessor::class);
        $this->app->bind(PublishesRetries::class, RetryPublisher::class);
        $this->app->bind('db.connector.pgsql', PostgresConnector::class);
        $this->app->singleton(DatabaseCircuitBreaker::class);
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
