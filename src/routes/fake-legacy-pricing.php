<?php

declare(strict_types=1);

use App\Http\Controllers\FakeLegacyPricingController;
use App\Http\Middleware\EnsureLocalEnvironment;
use App\Pricing\PricingXml;
use Illuminate\Support\Facades\Route;

Route::post(PricingXml::FAKE_PATH, FakeLegacyPricingController::class)
    ->middleware(EnsureLocalEnvironment::class);
