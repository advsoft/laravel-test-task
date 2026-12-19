<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\GetAccountSummaryAction;
use App\Models\TradingAccount;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ExplainSummary extends Command
{
    private const string DATE_FORMAT = 'Y-m-d';

    protected $signature = 'perf:explain-summary
        {account : trading_accounts.id}
        {from : Inclusive start date, Y-m-d}
        {to : Exclusive end date, Y-m-d}
        {--warm=1 : Query runs before EXPLAIN to warm the cache}';

    protected $description = 'Print EXPLAIN (ANALYZE, BUFFERS) for the account summary query.';

    public function handle(GetAccountSummaryAction $action): int
    {
        $accountId = $this->argument('account');
        $fromInput = $this->argument('from');
        $toInput = $this->argument('to');
        $warmOption = $this->option('warm');

        if (preg_match('/^\d+$/', $accountId) !== 1) {
            $this->error('Account must be a numeric trading_accounts.id.');

            return self::FAILURE;
        }

        $from = $this->parseDate($fromInput);
        $to = $this->parseDate($toInput);

        if ($from === null || $to === null) {
            $this->error('from and to must be dates in Y-m-d.');

            return self::FAILURE;
        }

        if (! $to->greaterThan($from)) {
            $this->error('to must be after from.');

            return self::FAILURE;
        }

        if (! is_string($warmOption) || preg_match('/^\d+$/', $warmOption) !== 1) {
            $this->error('--warm must be a non-negative integer.');

            return self::FAILURE;
        }

        $warm = (int) $warmOption;

        $account = TradingAccount::query()->find((int) $accountId);

        if (! $account instanceof TradingAccount) {
            $this->error('Account not found.');

            return self::FAILURE;
        }

        $query = $action->query($account, $from, $to);

        for ($run = 0; $run < $warm; $run++) {
            $query->get();
        }

        $rows = DB::select(
            'EXPLAIN (ANALYZE, BUFFERS, FORMAT TEXT) '.$query->toSql(),
            $query->getBindings(),
        );

        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }

            $plan = $row->{'QUERY PLAN'} ?? null;

            if (is_string($plan)) {
                $this->line($plan);
            }
        }

        return self::SUCCESS;
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat(self::DATE_FORMAT, $value, 'UTC');
        } catch (InvalidFormatException) {
            return null;
        }

        if (! $parsed instanceof CarbonImmutable || $parsed->format(self::DATE_FORMAT) !== $value) {
            return null;
        }

        return $parsed->startOfDay();
    }
}
