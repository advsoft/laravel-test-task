<?php

declare(strict_types=1);

namespace App\Providers;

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
        //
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
