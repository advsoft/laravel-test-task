<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\EventType;
use App\Enums\InboxOutcome;
use App\Enums\LedgerEntryType;
use App\Enums\PositionStatus;
use App\Enums\ProcessingOutcome;
use App\Events\PositionUpdated;
use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\UnknownAccountException;
use App\Models\EventInbox;
use App\Models\Position;
use App\Models\TradingAccount;
use App\Support\NumericString;
use BcMath\Number;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

final class TradeEventProcessor implements AppliesTradeEvents
{
    public function process(TradeEventPayload $event): ProcessingOutcome
    {
        $result = DB::transaction(function () use ($event): array {
            $inserted = DB::table('events_inbox')->insertOrIgnoreReturning(
                [
                    'event_id' => $event->eventId,
                    'event_type' => $event->eventType->value,
                    'login' => $event->login,
                    'payload_sha256' => $event->rawSha256,
                    'outcome' => InboxOutcome::Applied->value,
                    'processed_at' => now(),
                ],
                ['event_id'],
                'event_id',
            );

            if ($inserted->isEmpty()) {
                $stored = EventInbox::query()->find($event->eventId);

                if ($stored !== null && $stored->payload_sha256 !== $event->rawSha256) {
                    Log::warning('Duplicate event_id with a different payload hash; first body wins.', [
                        'event_id' => $event->eventId,
                        'stored_sha256' => $stored->payload_sha256,
                        'incoming_sha256' => $event->rawSha256,
                    ]);
                }

                return [ProcessingOutcome::Duplicate, null];
            }

            $account = TradingAccount::query()
                ->where('login', $event->login)
                ->lockForUpdate()
                ->first();

            if ($account === null) {
                throw new UnknownAccountException($event->login);
            }

            if ($account->currency !== $event->currency) {
                throw new CurrencyMismatchException($event->login, $event->currency, $account->currency);
            }

            $outcome = match ($event->eventType) {
                EventType::PositionOpened => $this->applyOpen($account, $event),
                EventType::PositionClosed => $this->applyClose($account, $event),
                EventType::BalanceAdjusted => $this->applyAdjust($account, $event),
            };

            $inboxOutcome = $outcome->inboxOutcome();

            if ($inboxOutcome === null) {
                throw new LogicException('A newly inserted inbox row cannot have a duplicate outcome.');
            }

            EventInbox::query()->where('event_id', $event->eventId)->update([
                'outcome' => $inboxOutcome->value,
            ]);

            $position = null;

            if ($event->eventType->isPositionEvent() && $outcome->shouldBroadcast()) {
                $position = Position::query()
                    ->where('trading_account_id', $account->id)
                    ->where('position_id', $event->positionId)
                    ->first();
            }

            return [$outcome, $position];
        });

        [$outcome, $position] = $result;

        if ($position instanceof Position) {
            $this->broadcast($position);
        }

        return $outcome;
    }

    private function applyOpen(TradingAccount $account, TradeEventPayload $event): ProcessingOutcome
    {
        $now = now();

        $rows = DB::select(
            <<<'SQL'
            INSERT INTO positions (
                trading_account_id, position_id, symbol, side, volume,
                open_price, close_price, profit, status, opened_at, closed_at,
                comment, open_event_id, close_event_id, created_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, ?, ?, NULL, ?, ?, NULL, ?, ?)
            ON CONFLICT (trading_account_id, position_id) DO UPDATE SET
                open_price = EXCLUDED.open_price,
                opened_at = EXCLUDED.opened_at,
                open_event_id = EXCLUDED.open_event_id,
                updated_at = EXCLUDED.updated_at
            WHERE positions.open_event_id IS NULL
            RETURNING (xmax = 0) AS inserted
            SQL,
            [
                $account->id,
                $event->positionId,
                $event->symbol,
                $event->side?->value,
                $event->volume,
                $event->price,
                PositionStatus::Open->value,
                $event->occurredAt,
                $event->comment,
                $event->eventId,
                $now,
                $now,
            ],
        );

        if ($rows === []) {
            return ProcessingOutcome::Noop;
        }

        $inserted = $rows[0]->inserted ?? false;

        return $this->pgBool($inserted) ? ProcessingOutcome::Applied : ProcessingOutcome::Merged;
    }

    private function applyClose(TradingAccount $account, TradeEventPayload $event): ProcessingOutcome
    {
        $updated = DB::update(
            <<<'SQL'
            UPDATE positions
            SET close_price = ?, profit = ?, closed_at = ?, status = ?, close_event_id = ?, updated_at = ?
            WHERE trading_account_id = ? AND position_id = ? AND close_event_id IS NULL
            SQL,
            [
                $event->price,
                $event->profit,
                $event->occurredAt,
                PositionStatus::Closed->value,
                $event->eventId,
                now(),
                $account->id,
                $event->positionId,
            ],
        );

        $wroteClose = $updated > 0;

        if (! $wroteClose) {
            $existing = Position::query()
                ->where('trading_account_id', $account->id)
                ->where('position_id', $event->positionId)
                ->first();

            if ($existing !== null) {
                return ProcessingOutcome::Noop;
            }

            $now = now();
            $inserted = DB::table('positions')->insertOrIgnoreReturning(
                [
                    'trading_account_id' => $account->id,
                    'position_id' => $event->positionId,
                    'symbol' => $event->symbol,
                    'side' => $event->side?->value,
                    'volume' => $event->volume,
                    'open_price' => null,
                    'close_price' => $event->price,
                    'profit' => $event->profit,
                    'status' => PositionStatus::Closed->value,
                    'opened_at' => null,
                    'closed_at' => $event->occurredAt,
                    'comment' => $event->comment,
                    'open_event_id' => null,
                    'close_event_id' => $event->eventId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                ['id'],
                ['trading_account_id', 'position_id'],
            );

            $wroteClose = $inserted->isNotEmpty();
        }

        if (! $wroteClose) {
            return ProcessingOutcome::Noop;
        }

        $credited = $this->credit(
            $account,
            $event,
            LedgerEntryType::TradeProfit,
            $event->profit ?? '0',
            $event->positionId,
        );

        return $credited ? ProcessingOutcome::Applied : ProcessingOutcome::Noop;
    }

    private function applyAdjust(TradingAccount $account, TradeEventPayload $event): ProcessingOutcome
    {
        $credited = $this->credit(
            $account,
            $event,
            LedgerEntryType::BalanceAdjustment,
            $event->profit ?? '0',
            null,
        );

        return $credited ? ProcessingOutcome::Applied : ProcessingOutcome::Noop;
    }

    private function credit(
        TradingAccount $account,
        TradeEventPayload $event,
        LedgerEntryType $type,
        string $amount,
        ?int $positionId,
    ): bool {
        $balanceAfter = (string) (new Number(NumericString::of($account->balance)))->add(NumericString::of($amount));

        $inserted = DB::table('ledger_entries')->insertOrIgnoreReturning(
            [
                'trading_account_id' => $account->id,
                'event_id' => $event->eventId,
                'type' => $type->value,
                'amount' => $amount,
                'balance_after' => $balanceAfter,
                'position_id' => $positionId,
                'occurred_at' => $event->occurredAt,
                'created_at' => now(),
            ],
            ['id'],
            'event_id',
        );

        if ($inserted->isEmpty()) {
            return false;
        }

        DB::update(
            'UPDATE trading_accounts SET balance = balance + ?, updated_at = ? WHERE id = ?',
            [$amount, now(), $account->id],
        );

        $account->balance = $balanceAfter;

        return true;
    }

    private function broadcast(Position $position): void
    {
        try {
            PositionUpdated::dispatch($position);
        } catch (Throwable $exception) {
            Log::error('Failed to dispatch PositionUpdated after commit.', [
                'position_id' => $position->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function pgBool(mixed $value): bool
    {
        return $value === true || $value === 't' || $value === 1 || $value === '1';
    }
}
