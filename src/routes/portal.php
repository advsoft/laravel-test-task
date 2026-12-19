<?php

declare(strict_types=1);

use App\Http\Controllers\PortalController;
use App\Http\Middleware\EnsureLocalEnvironment;
use Illuminate\Support\Facades\Route;

Route::get('/portal', PortalController::class)
    ->middleware(EnsureLocalEnvironment::class);
