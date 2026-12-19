<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\EventType;
use App\Enums\PositionSide;
use App\Enums\PositionStatus;
use App\Exceptions\MalformedEventException;
use App\Ingestion\TradeEventPayload;
use App\Models\Position;
use App\Models\TradingAccount;
use App\Simulation\DemoTradeTarget;
use App\Simulation\SymbolCatalog;
use App\Simulation\SymbolSpec;
use App\Simulation\TradeEventPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class OpenDemoTrade extends Command
{
    private const string DEFAULT_VOLUME = '1.00';

    private const string DEFAULT_OPEN_PROFIT = '0.00';

    private const int WAIT_POLL_MICROSECONDS = 200_000;

    protected $signature = 'trades:open
        {--account= : trading_accounts.id; defaults to the lowest account id}
        {--login= : MT5 login}
        {--symbol= : Symbol; defaults to the first catalog symbol}
        {--side=buy : buy or sell}
        {--volume=1.00 : Volume in lots, decimal string}
        {--price= : Open price, decimal string; catalog default for the symbol}
        {--comment= : Free-text comment}
        {--position-id= : MT5 ticket; generated if omitted}
        {--wait=10 : Seconds to wait for ingest; 0 skips the wait}';

    protected $description = 'Publish one position.opened event so the positions widget can show a new row.';

    public function handle(
        DemoTradeTarget $target,
        SymbolCatalog $catalog,
        TradeEventPublisher $publisher,
    ): int {
        try {
            $account = $target->account($this->stringOption('account'), $this->stringOption('login'));
            $symbol = $this->symbol($catalog);
            $side = $this->side();
            $volume = $this->stringOption('volume') ?? self::DEFAULT_VOLUME;
            $price = $this->price($catalog, $symbol);
            $comment = $this->commentOption();
            $positionId = $this->positionId($account);
            $waitSeconds = $this->waitSeconds();
            $payload = $this->payload($account, $positionId, $symbol, $side, $volume, $price, $comment);
        } catch (InvalidArgumentException|MalformedEventException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $publisher->publish($account->login, $payload);

        $this->info('Published '.EventType::PositionOpened->value.'.');
        $this->line('Account id: '.$account->id);
        $this->line('Login: '.$account->login);
        $this->line('Position id: '.$positionId);
        $this->line('Symbol: '.$symbol.' '.$side->value.' '.$volume.' @ '.$price);

        if ($waitSeconds === 0) {
            $this->line('Skipped ingest wait. The widget updates after the consumers apply the event.');

            return self::SUCCESS;
        }

        if (! $this->waitUntilOpen($account, $positionId, $waitSeconds)) {
            $this->error('The event was published, but the position is not open yet. Check that the consumer services are running.');

            return self::FAILURE;
        }

        $this->info('Position is open. The /portal table should show the new row.');

        return self::SUCCESS;
    }

    private function symbol(SymbolCatalog $catalog): string
    {
        $option = $this->stringOption('symbol');

        if ($option !== null) {
            return $option;
        }

        $first = $catalog->all()[0] ?? null;

        if (! $first instanceof SymbolSpec) {
            throw new InvalidArgumentException('The symbol catalog is empty.');
        }

        return $first->symbol;
    }

    private function side(): PositionSide
    {
        $value = $this->stringOption('side') ?? PositionSide::Buy->value;
        $side = PositionSide::tryFrom($value);

        if ($side === null) {
            throw new InvalidArgumentException('Option --side must be '.PositionSide::Buy->value.' or '.PositionSide::Sell->value.'.');
        }

        return $side;
    }

    private function price(SymbolCatalog $catalog, string $symbol): string
    {
        $option = $this->stringOption('price');

        if ($option !== null) {
            return $option;
        }

        foreach ($catalog->all() as $spec) {
            if ($spec->symbol === $symbol) {
                return $spec->startPrice;
            }
        }

        throw new InvalidArgumentException('Option --price is required for a symbol that is not in the catalog.');
    }

    private function commentOption(): ?string
    {
        $comment = $this->option('comment');

        if (! is_string($comment) || $comment === '') {
            return null;
        }

        return $comment;
    }

    private function positionId(TradingAccount $account): int
    {
        $option = $this->stringOption('position-id');

        if ($option !== null) {
            if (preg_match('/^[1-9]\d*$/', $option) !== 1) {
                throw new InvalidArgumentException('Option --position-id must be a positive integer.');
            }

            $positionId = (int) $option;
        } else {
            $max = Position::query()
                ->where('trading_account_id', $account->id)
                ->max('position_id');
            $positionId = is_numeric($max) ? ((int) $max) + 1 : 1;
        }

        $existing = Position::query()
            ->where('trading_account_id', $account->id)
            ->where('position_id', $positionId)
            ->first();

        if ($existing !== null && $existing->status === PositionStatus::Open) {
            throw new InvalidArgumentException("Position [{$positionId}] is already open on this account.");
        }

        return $positionId;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(
        TradingAccount $account,
        int $positionId,
        string $symbol,
        PositionSide $side,
        string $volume,
        string $price,
        ?string $comment,
    ): array {
        $payload = [
            'event_id' => (string) Str::uuid(),
            'event_type' => EventType::PositionOpened->value,
            'occurred_at' => CarbonImmutable::now('UTC')->toIso8601ZuluString(),
            'login' => $account->login,
            'position_id' => $positionId,
            'symbol' => $symbol,
            'side' => $side->value,
            'volume' => $volume,
            'price' => $price,
            'profit' => self::DEFAULT_OPEN_PROFIT,
            'currency' => $account->currency,
            'comment' => $comment,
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

    private function waitUntilOpen(TradingAccount $account, int $positionId, int $waitSeconds): bool
    {
        $deadline = microtime(true) + $waitSeconds;

        do {
            $open = Position::query()
                ->where('trading_account_id', $account->id)
                ->where('position_id', $positionId)
                ->where('status', PositionStatus::Open)
                ->exists();

            if ($open) {
                return true;
            }

            usleep(self::WAIT_POLL_MICROSECONDS);
        } while (microtime(true) < $deadline);

        return Position::query()
            ->where('trading_account_id', $account->id)
            ->where('position_id', $positionId)
            ->where('status', PositionStatus::Open)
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
