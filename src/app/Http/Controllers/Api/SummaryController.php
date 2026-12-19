<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\GetAccountSummaryAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\SummaryRequest;
use App\Http\Resources\SymbolSummaryResource;
use App\Models\TradingAccount;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class SummaryController extends Controller
{
    public function __invoke(
        SummaryRequest $request,
        TradingAccount $account,
        GetAccountSummaryAction $action,
    ): AnonymousResourceCollection {
        return SymbolSummaryResource::collection(
            $action->handle($account, $request->from(), $request->to()),
        )->additional([
            'meta' => [
                'from' => $request->from()->toDateString(),
                'to' => $request->to()->toDateString(),
            ],
        ]);
    }
}
