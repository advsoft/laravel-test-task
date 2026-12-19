<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EventType;
use App\Enums\PositionStatus;
use App\Exceptions\MalformedEventException;
use App\Ingestion\TradeEventPayload;
use App\Models\Position;
use App\Models\TradingAccount;
use App\Simulation\DemoTradeTarget;
use App\Simulation\SymbolCatalog;
use App\Simulation\TradeEventPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CloseDemoTrade extends Command
{
    private const string DEFAULT_PROFIT = '0.00';

    private const int WAIT_POLL_MICROSECONDS = 200_000;

    protected $signature = 'trades:close
        {position-id? : MT5 ticket; newest open position if omitted}
        {--account= : trading_accounts.id; defaults to the lowest account id}
        {--login= : MT5 login}
        {--price= : Close price, decimal string; open price or catalog default}
        {--profit=0.00 : Realised profit, decimal string}
        {--wait=10 : Seconds to wait for ingest; 0 skips the wait}';

    protected $description = 'Publish one position.closed event so the positions widget can drop a row.';

    public function handle(
        DemoTradeTarget $target,
        SymbolCatalog $catalog,
        TradeEventPublisher $publisher,
    ): int {
        try {
            $account = $target->account($this->stringOption('account'), $this->stringOption('login'));
            $position = $this->openPosition($account);
            $price = $this->price($catalog, $position);
            $profit = $this->stringOption('profit') ?? self::DEFAULT_PROFIT;
            $waitSeconds = $this->waitSeconds();
            $payload = $this->payload($account, $position, $price, $profit);
        } catch (InvalidArgumentException|MalformedEventException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $publisher->publish($account->login, $payload);

        $this->info('Published '.EventType::PositionClosed->value.'.');
        $this->line('Account id: '.$account->id);
        $this->line('Login: '.$account->login);
        $this->line('Position id: '.$position->position_id);
        $this->line('Symbol: '.$position->symbol);

        if ($waitSeconds === 0) {
            $this->line('Skipped ingest wait. The widget updates after the consumers apply the event.');

            return self::SUCCESS;
        }

        if (! $this->waitUntilClosed($account, $position->position_id, $waitSeconds)) {
            $this->error('The event was published, but the position is not closed yet. Check that the consumer services are running.');

            return self::FAILURE;
        }

        $this->info('Position is closed. The /portal table should drop the row.');

        return self::SUCCESS;
    }

    private function openPosition(TradingAccount $account): Position
    {
        $argument = $this->argument('position-id');
        $query = Position::query()
            ->where('trading_account_id', $account->id)
            ->where('status', PositionStatus::Open);

        if (is_string($argument) && $argument !== '') {
            if (preg_match('/^[1-9]\d*$/', $argument) !== 1) {
                throw new InvalidArgumentException('Argument position-id must be a positive integer.');
            }

            $position = $query->where('position_id', (int) $argument)->first();

            if ($position === null) {
                throw new InvalidArgumentException("No open position [{$argument}] on this account.");
            }

            return $position;
        }

        $position = $query->orderByDesc('id')->first();

        if ($position === null) {
            throw new InvalidArgumentException('This account has no open positions to close.');
        }

        return $position;
    }

    private function price(SymbolCatalog $catalog, Position $position): string
    {
        $option = $this->stringOption('price');

        if ($option !== null) {
            return $option;
        }

        if (is_string($position->open_price) && $position->open_price !== '') {
            return $position->open_price;
        }

        foreach ($catalog->all() as $spec) {
            if ($spec->symbol === $position->symbol) {
                return $spec->startPrice;
            }
        }

        throw new InvalidArgumentException('Option --price is required when the open price is missing.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(
        TradingAccount $account,
        Position $position,
        string $price,
        string $profit,
    ): array {
        $payload = [
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::PositionClosed->value,
            'occurred_at' => CarbonImmutable::now('UTC')->toIso8601ZuluString(),
            'login' => $account->login,
            'position_id' => $position->position_id,
            'symbol' => $position->symbol,
            'side' => $position->side->value,
            'volume' => $position->volume,
            'price' => $price,
            'profit' => $profit,
            'currency' => $account->currency,
            'comment' => $position->comment,
        ];

        TradeEventPayload::fromJson(json_encode($payload, JSON_THROW_ON_ERROR));

        return $payload;
    }

    private function waitSeconds(): int
    {
        $raw = $this->option('wait');

        if (! is_string($raw) || preg_match('/^\d+$/', $raw) !== 1) {
            throw new InvalidArgumentException('Option --wait must be a non-negative integer.');
        }

        return (int) $raw;
    }

    private function waitUntilClosed(TradingAccount $account, int $positionId, int $waitSeconds): bool
    {
        $deadline = microtime(true) + $waitSeconds;

        do {
            $closed = Position::query()
                ->where('trading_account_id', $account->id)
                ->where('position_id', $positionId)
                ->where('status', PositionStatus::Closed)
                ->exists();

            if ($closed) {
                return true;
            }

            usleep(self::WAIT_POLL_MICROSECONDS);
        } while (microtime(true) < $deadline);

        return Position::query()
            ->where('trading_account_id', $account->id)
            ->where('position_id', $positionId)
            ->where('status', PositionStatus::Closed)
            ->exists();
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        if (! is_string($value) || $value === '') {
            return null;
        }

        return $value;
    }
}
