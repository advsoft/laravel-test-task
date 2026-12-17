<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TradingAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountController extends Controller
{
    public function update(Request $request, int $id): JsonResponse
    {
        // Not sure about exact fields that are allowed to be updated
        // Just a sample of what should be done
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
        ]);

        $account = TradingAccount::findOrFail($id);
        $account->update($data);

        return response()->json($account);
    }

    public function statement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer'],
            'from' => ['required', 'date'],
        ]);

        $account = TradingAccount::findOrFail($data['account_id']);

        $rows = DB::table('positions')
            ->where('account_id', $account->id)
            ->where('closed_at', '>=', $data['from'])
            ->paginate();

        // COALESCE turns "no positions" into a total of 0
        // CAST keeps fx_rate numeric; a bare binding would be text
        $total = DB::table('positions')
            ->selectRaw('COALESCE(SUM(profit), 0) * CAST(? AS numeric) AS total', 
              [$account->fx_rate])
            ->where('account_id', $account->id)
            ->where('closed_at', '>=', $data['from'])
            ->value('total');

        Log::info('Statement generated', ['account_id' => $account->id]);

        return response()->json(['rows' => $rows, 'total' => $total]);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            // assumed scale 0,8
            'amount' => ['required', 'decimal:0,8', 'gt:0'],
        ]);

        // Balance debit and the outbox row commit together. payout() is not called here.
        $outboxId = DB::transaction(function () use ($id, $data) {
            $account = TradingAccount::whereKey($id)->lockForUpdate()->firstOrFail();

            $debited = DB::update(
                'UPDATE trading_accounts SET balance = balance - ? WHERE id = ? AND balance >= ?',
                [$data['amount'], $account->id, $data['amount']]
            );

            if ($debited !== 1) {
                return null;
            }

            return DB::table('outbox')->insertGetId([
                'type' => 'payout',
                'payload' => json_encode([
                    'account_id' => $account->id,
                    'amount' => $data['amount'],
                ]),
                'status' => 'pending',
            ]);
        });

        if ($outboxId === null) {
            // We probably want to log something here
            return response()->json(['ok' => false]);
        }

        // A worker takes pending rows and calls payout() with the outbox id as the idempotency key.
        // If payout() is still failing after a few attempts, credit the balance back in a new transaction.
        // A timeout is unknown: leave the row pending until reconciliation can match this id with the provider.
        return response()->json(['ok' => true]);
    }
}
