<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TradingAccountResource;
use App\Models\TradingAccount;
use Illuminate\Support\Facades\Gate;

final class TradingAccountController extends Controller
{
    public function show(TradingAccount $account): TradingAccountResource
    {
        Gate::authorize('view', $account);

        return new TradingAccountResource($account);
    }
}
