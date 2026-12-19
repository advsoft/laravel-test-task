<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\ListOpenPositionsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListPositionsRequest;
use App\Http\Resources\PositionResource;
use App\Models\TradingAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class PositionController extends Controller
{
    public function index(
        ListPositionsRequest $request,
        TradingAccount $account,
        ListOpenPositionsAction $action,
    ): AnonymousResourceCollection {
        return PositionResource::collection(
            $action->handle($account, $request->symbol(), $request->perPage()),
        );
    }
}
