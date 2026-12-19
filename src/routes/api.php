<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PositionController;
use App\Http\Controllers\Api\SummaryController;
use App\Http\Controllers\Api\TradingAccountController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/accounts/{account}', [TradingAccountController::class, 'show'])->whereNumber('account');
    Route::get('/accounts/{account}/positions', [PositionController::class, 'index'])->whereNumber('account');
    Route::get('/accounts/{account}/summary', SummaryController::class)->whereNumber('account');
});
