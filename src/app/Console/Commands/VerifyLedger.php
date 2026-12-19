<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LedgerEntry;
use App\Models\TradingAccount;
use App\Support\NumericString;
use BcMath\Number;
use Illuminate\Console\Command;

final class VerifyLedger extends Command
{
    protected $signature = 'ledger:verify';

    protected $description = 'Compare each account balance with the sum of its ledger entries.';

    public function handle(): int
    {
        $accounts = TradingAccount::query()
            ->withSum('ledgerEntries as ledger_sum', 'amount')
            ->orderBy('id')
            ->get();

        $mismatches = [];

        foreach ($accounts as $account) {
            $balance = $account->balance;
            $sum = $account->ledger_sum === null ? '0' : (string) $account->ledger_sum;

            if ((new Number(NumericString::of($balance)))->compare(NumericString::of($sum)) !== 0) {
                $mismatches[] = [
                    $account->id,
                    $account->login,
                    $balance,
                    $sum,
                ];
            }
        }

        $duplicates = LedgerEntry::query()
            ->select('event_id')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('event_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($mismatches === [] && $duplicates->isEmpty()) {
            $this->info('Ledger matches balances for '.$accounts->count().' accounts.');

            return self::SUCCESS;
        }

        if ($mismatches !== []) {
            $this->error('Balance mismatches:');
            $this->table(['id', 'login', 'balance', 'ledger_sum'], $mismatches);
        }

        if ($duplicates->isNotEmpty()) {
            $this->error('Duplicate ledger event_id values:');
            $table = [];

            foreach ($duplicates as $duplicate) {
                $table[] = [$duplicate->event_id, $duplicate->getAttribute('total')];
            }

            $this->table(['event_id', 'count'], $table);
        }

        return self::FAILURE;
    }
}
