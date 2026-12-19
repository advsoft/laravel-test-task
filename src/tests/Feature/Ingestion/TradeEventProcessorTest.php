<?php

declare(strict_types=1);

namespace Tests\Feature\Ingestion;

use App\Enums\InboxOutcome;
use App\Enums\PositionStatus;
use App\Enums\ProcessingOutcome;
use App\Events\PositionUpdated;
use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\UnknownAccountException;
use App\Ingestion\TradeEventProcessor;
use App\Models\EventInbox;
use App\Models\LedgerEntry;
use App\Models\Position;
use App\Models\TradingAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\Support\TradeEventFixture;
use Tests\TestCase;

final class TradeEventProcessorTest extends TestCase
{
    use RefreshDatabase;

    private TradeEventProcessor $processor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->processor = app(TradeEventProcessor::class);
        Event::fake([PositionUpdated::class]);
    }

    public function test_duplicate_event_does_not_change_balance_or_broadcast_again(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '100.0000']);
        $opened = TradeEventFixture::opened($account->login);
        $closed = TradeEventFixture::closed($account->login, profit: '25.50');

        $this->processor->process($opened);
        $this->processor->process($closed);
        Event::fake([PositionUpdated::class]);

        $outcome = $this->processor->process($closed);

        $this->assertSame(ProcessingOutcome::Duplicate, $outcome);
        $this->assertSame('125.5000', $account->fresh()->balance);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertDatabaseCount('events_inbox', 2);
        $this->assertDatabaseCount('positions', 1);
        Event::assertNotDispatched(PositionUpdated::class);
    }

    public function test_same_event_id_with_different_body_is_skipped_and_logged(): void
    {
        Log::spy();

        $account = TradingAccount::factory()->create(['balance' => '0.0000']);
        $eventId = '8f14e45f-ceea-4f7a-9d1b-2a6c5e0b1a11';
        $first = TradeEventFixture::adjusted($account->login, '10.00', ['event_id' => $eventId]);
        $second = TradeEventFixture::adjusted($account->login, '99.00', ['event_id' => $eventId]);

        $this->processor->process($first);
        $outcome = $this->processor->process($second);

        $this->assertSame(ProcessingOutcome::Duplicate, $outcome);
        $this->assertSame('10.0000', $account->fresh()->balance);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_second_close_with_different_event_id_does_not_credit_again(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '0.0000']);
        $this->processor->process(TradeEventFixture::opened($account->login));
        $this->processor->process(TradeEventFixture::closed($account->login, profit: '25.50'));

        $outcome = $this->processor->process(TradeEventFixture::closed($account->login, profit: '40.00'));

        $this->assertSame(ProcessingOutcome::Noop, $outcome);
        $this->assertSame('25.5000', $account->fresh()->balance);
        $this->assertDatabaseCount('ledger_entries', 1);

        $position = Position::query()->firstOrFail();
        $this->assertSame('25.5000', $position->profit);
        $this->assertSame(PositionStatus::Closed, $position->status);
    }

    public function test_close_before_open_matches_in_order_result(): void
    {
        $inOrder = TradingAccount::factory()->create(['login' => 8_000_001, 'balance' => '0.0000']);
        $reordered = TradingAccount::factory()->create(['login' => 8_000_002, 'balance' => '0.0000']);

        $openA = TradeEventFixture::opened($inOrder->login, positionId: 55, price: '1.08000');
        $closeA = TradeEventFixture::closed($inOrder->login, positionId: 55, price: '1.09000', profit: '15.00');
        $this->processor->process($openA);
        $this->processor->process($closeA);

        $closeB = TradeEventFixture::closed($reordered->login, positionId: 55, price: '1.09000', profit: '15.00');
        $openB = TradeEventFixture::opened($reordered->login, positionId: 55, price: '1.08000');
        $this->processor->process($closeB);
        $merged = $this->processor->process($openB);

        $this->assertSame(ProcessingOutcome::Merged, $merged);
        $this->assertSame($inOrder->fresh()->balance, $reordered->fresh()->balance);
        $this->assertSame('15.0000', $reordered->fresh()->balance);

        $left = Position::query()->where('trading_account_id', $inOrder->id)->firstOrFail();
        $right = Position::query()->where('trading_account_id', $reordered->id)->firstOrFail();

        $this->assertSame($left->open_price, $right->open_price);
        $this->assertSame($left->close_price, $right->close_price);
        $this->assertSame($left->profit, $right->profit);
        $this->assertSame($left->status, $right->status);
        $this->assertNotNull($right->opened_at);
        $this->assertSame(InboxOutcome::Merged, EventInbox::query()->find($openB->eventId)?->outcome);
    }

    public function test_balance_adjusted_credits_and_debits_exact_strings(): void
    {
        $account = TradingAccount::factory()->create(['balance' => '100.0000']);

        $this->processor->process(TradeEventFixture::adjusted($account->login, '10.2500'));
        $this->assertSame('110.2500', $account->fresh()->balance);

        $this->processor->process(TradeEventFixture::adjusted($account->login, '-3.5000'));
        $this->assertSame('106.7500', $account->fresh()->balance);
        $this->assertDatabaseCount('ledger_entries', 2);
        $this->assertSame('106.7500', LedgerEntry::query()->orderByDesc('id')->firstOrFail()->balance_after);
    }

    public function test_unknown_login_rolls_back_inbox_row(): void
    {
        $this->expectException(UnknownAccountException::class);

        try {
            $this->processor->process(TradeEventFixture::adjusted(1_111_111, '1.00'));
        } finally {
            $this->assertDatabaseCount('events_inbox', 0);
        }
    }

    public function test_currency_mismatch_rolls_back_inbox_row(): void
    {
        $account = TradingAccount::factory()->create(['currency' => 'USD']);

        $this->expectException(CurrencyMismatchException::class);

        try {
            $this->processor->process(TradeEventFixture::adjusted($account->login, '1.00', ['currency' => 'EUR']));
        } finally {
            $this->assertDatabaseCount('events_inbox', 0);
        }
    }

    public function test_position_updated_is_dispatched_only_for_applied_and_merged(): void
    {
        $account = TradingAccount::factory()->create();

        $this->processor->process(TradeEventFixture::opened($account->login, positionId: 77));
        Event::assertDispatchedTimes(PositionUpdated::class, 1);

        $this->processor->process(TradeEventFixture::closed($account->login, positionId: 77, profit: '5.00'));
        Event::assertDispatchedTimes(PositionUpdated::class, 2);

        $this->processor->process(TradeEventFixture::closed($account->login, positionId: 77, profit: '9.00'));
        Event::assertDispatchedTimes(PositionUpdated::class, 2);

        $this->processor->process(TradeEventFixture::adjusted($account->login, '1.00'));
        Event::assertDispatchedTimes(PositionUpdated::class, 2);
    }
}
