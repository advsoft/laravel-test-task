<?php

declare(strict_types=1);

namespace Tests\Feature\Ingestion;

use App\Enums\DlqReason;
use App\Enums\ProcessingOutcome;
use App\Ingestion\AppliesTradeEvents;
use App\Ingestion\DatabaseCircuitBreaker;
use App\Ingestion\IngestMessageHandler;
use App\Ingestion\KafkaHeaders;
use App\Ingestion\PublishesRetries;
use App\Ingestion\RetryMessageHandler;
use App\Ingestion\TradeEventPayload;
use App\Models\TradingAccount;
use App\Support\TradeLedgerConfig;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Junges\Kafka\Contracts\Consumer;
use Junges\Kafka\Contracts\ConsumerMessage;
use Junges\Kafka\Contracts\ProducerMessage;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\ConsumedMessage;
use Mockery;
use PDOException;
use RuntimeException;
use Tests\Support\TradeEventFixture;
use Tests\TestCase;

final class MessageHandlerTest extends TestCase
{
    use RefreshDatabase;

    public function test_transient_ingest_failure_publishes_to_retry_then_commits(): void
    {
        Kafka::fake();
        $this->bindFailingProcessor('40P01');

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once()->andReturnUsing(function (): void {
            Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->retryTopic());
        });

        $message = $this->consumed(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345)));

        app(IngestMessageHandler::class)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->retryTopic(), function (ProducerMessage $published) use ($message): bool {
            return $published->getKey() === $message->getKey()
                && $published->getBody() === $message->getBody()
                && ($published->getHeaders()[KafkaHeaders::ATTEMPTS] ?? null) === '1';
        });
    }

    public function test_failed_retry_publish_does_not_commit(): void
    {
        $this->bindFailingProcessor('40P01');
        $this->app->instance(PublishesRetries::class, new class implements PublishesRetries
        {
            public function publish(ConsumerMessage $original, int $attempts, DateTimeInterface $retryAt): void
            {
                throw new RuntimeException('broker unavailable');
            }

            public function republish(ConsumerMessage $original): void
            {
                throw new RuntimeException('broker unavailable');
            }
        });

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldNotReceive('commit');

        $this->expectException(RuntimeException::class);

        app(IngestMessageHandler::class)(
            $this->consumed(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345))),
            $consumer,
        );
    }

    public function test_open_circuit_retries_ingest_without_calling_the_processor(): void
    {
        Kafka::fake();
        $processor = $this->bindCountingProcessor();
        app(DatabaseCircuitBreaker::class)->recordFailure();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        app(IngestMessageHandler::class)(
            $this->consumed(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345))),
            $consumer,
        );

        $this->assertSame(0, $processor->calls);
        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->retryTopic());
    }

    public function test_unavailable_database_opens_the_circuit_for_the_next_ingest_message(): void
    {
        Kafka::fake();
        $processor = $this->bindCountingProcessor('08006');

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->twice();

        $handler = app(IngestMessageHandler::class);
        $handler($this->consumed(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345))), $consumer);
        $handler($this->consumed(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_346))), $consumer);

        $this->assertSame(1, $processor->calls);
    }

    public function test_open_circuit_republishes_due_retry_without_incrementing_attempts(): void
    {
        Kafka::fake();
        $processor = $this->bindCountingProcessor();
        app(DatabaseCircuitBreaker::class)->recordFailure();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        app(RetryMessageHandler::class)(
            $this->consumed(
                TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345)),
                headers: $this->dueRetryHeaders(),
            ),
            $consumer,
        );

        $this->assertSame(0, $processor->calls);
        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->retryTopic(), function (ProducerMessage $published): bool {
            return ($published->getHeaders()[KafkaHeaders::ATTEMPTS] ?? null) === '1';
        });
        Kafka::assertNothingPublishedOn(app(TradeLedgerConfig::class)->dlqTopic());
    }

    public function test_poison_ingest_message_goes_to_dlq_with_original_key_body_and_reason(): void
    {
        Kafka::fake();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        $body = '{not-json';
        $message = $this->consumed($body, key: '5012345');

        app(IngestMessageHandler::class)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->dlqTopic(), function (ProducerMessage $published) use ($body): bool {
            return $published->getKey() === '5012345'
                && $published->getBody() === $body
                && ($published->getHeaders()[KafkaHeaders::DLQ_REASON] ?? null) === DlqReason::InvalidJson->value;
        });
    }

    public function test_retry_message_that_is_not_due_is_republished_to_the_tail(): void
    {
        Kafka::fake();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        $body = TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345));
        $retryAt = CarbonImmutable::now('UTC')->addMinutes(5)->toIso8601String();
        $message = $this->consumed($body, headers: [
            KafkaHeaders::ATTEMPTS => '1',
            KafkaHeaders::RETRY_AT => $retryAt,
            KafkaHeaders::CORRELATION_ID => 'corr-1',
        ]);

        app(RetryMessageHandler::class)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->retryTopic(), function (ProducerMessage $published) use ($body, $retryAt): bool {
            return $published->getBody() === $body
                && ($published->getHeaders()[KafkaHeaders::RETRY_AT] ?? null) === $retryAt;
        });
    }

    public function test_fifth_failed_retry_attempt_goes_to_dlq_with_retries_exhausted(): void
    {
        Kafka::fake();
        $this->bindFailingProcessor('40P01');

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        $message = $this->consumed(
            TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345)),
            headers: [
                KafkaHeaders::ATTEMPTS => '4',
                KafkaHeaders::RETRY_AT => CarbonImmutable::now('UTC')->subSecond()->toIso8601String(),
            ],
        );

        app(RetryMessageHandler::class)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->dlqTopic(), function (ProducerMessage $published): bool {
            return ($published->getHeaders()[KafkaHeaders::DLQ_REASON] ?? null) === DlqReason::RetriesExhausted->value
                && ($published->getHeaders()[KafkaHeaders::ATTEMPTS] ?? null) === '5';
        });
    }

    public function test_poison_on_retry_topic_goes_straight_to_dlq(): void
    {
        Kafka::fake();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        $message = $this->consumed('{bad', headers: [
            KafkaHeaders::ATTEMPTS => '2',
            KafkaHeaders::RETRY_AT => CarbonImmutable::now('UTC')->subSecond()->toIso8601String(),
        ]);

        app(RetryMessageHandler::class)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->dlqTopic(), function (ProducerMessage $published): bool {
            return ($published->getHeaders()[KafkaHeaders::DLQ_REASON] ?? null) === DlqReason::InvalidJson->value;
        });
        Kafka::assertNothingPublishedOn(app(TradeLedgerConfig::class)->retryTopic());
    }

    public function test_unknown_account_on_ingest_goes_to_dlq_and_leaves_no_inbox_row(): void
    {
        $this->assertPoisonGoesToDlq(
            handler: IngestMessageHandler::class,
            body: TradeEventFixture::json(TradeEventFixture::openedArray(1_111_111)),
            key: '1111111',
            reason: DlqReason::UnknownAccount,
        );
    }

    public function test_currency_mismatch_on_ingest_goes_to_dlq_and_leaves_no_inbox_row(): void
    {
        $account = TradingAccount::factory()->create(['currency' => 'USD']);

        $this->assertPoisonGoesToDlq(
            handler: IngestMessageHandler::class,
            body: TradeEventFixture::json(TradeEventFixture::openedArray($account->login, ['currency' => 'EUR'])),
            key: (string) $account->login,
            reason: DlqReason::CurrencyMismatch,
        );
    }

    public function test_unknown_account_on_retry_goes_to_dlq_and_leaves_no_inbox_row(): void
    {
        $this->assertPoisonGoesToDlq(
            handler: RetryMessageHandler::class,
            body: TradeEventFixture::json(TradeEventFixture::openedArray(1_111_111)),
            key: '1111111',
            reason: DlqReason::UnknownAccount,
            headers: $this->dueRetryHeaders(),
        );
    }

    public function test_currency_mismatch_on_retry_goes_to_dlq_and_leaves_no_inbox_row(): void
    {
        $account = TradingAccount::factory()->create(['currency' => 'USD']);

        $this->assertPoisonGoesToDlq(
            handler: RetryMessageHandler::class,
            body: TradeEventFixture::json(TradeEventFixture::openedArray($account->login, ['currency' => 'EUR'])),
            key: (string) $account->login,
            reason: DlqReason::CurrencyMismatch,
            headers: $this->dueRetryHeaders(),
        );
    }

    /**
     * @param  class-string<IngestMessageHandler|RetryMessageHandler>  $handler
     * @param  array<string, string>  $headers
     */
    private function assertPoisonGoesToDlq(
        string $handler,
        string $body,
        string $key,
        DlqReason $reason,
        array $headers = [],
    ): void {
        Kafka::fake();

        $consumer = Mockery::mock(Consumer::class);
        $consumer->shouldReceive('commit')->once();

        $message = $this->consumed($body, key: $key, headers: $headers);

        app($handler)($message, $consumer);

        Kafka::assertPublishedOn(app(TradeLedgerConfig::class)->dlqTopic(), function (ProducerMessage $published) use ($key, $body, $reason): bool {
            return $published->getKey() === $key
                && $published->getBody() === $body
                && ($published->getHeaders()[KafkaHeaders::DLQ_REASON] ?? null) === $reason->value;
        });
        Kafka::assertNothingPublishedOn(app(TradeLedgerConfig::class)->retryTopic());
        $this->assertDatabaseCount('events_inbox', 0);
    }

    /**
     * @return array<string, string>
     */
    private function dueRetryHeaders(): array
    {
        return [
            KafkaHeaders::ATTEMPTS => '1',
            KafkaHeaders::RETRY_AT => CarbonImmutable::now('UTC')->subSecond()->toIso8601String(),
        ];
    }

    private function bindFailingProcessor(string $sqlState): void
    {
        $this->bindCountingProcessor($sqlState);
    }

    /**
     * @return AppliesTradeEvents&object{calls: int}
     */
    private function bindCountingProcessor(?string $sqlState = null): AppliesTradeEvents
    {
        $processor = new class($sqlState) implements AppliesTradeEvents
        {
            public int $calls = 0;

            public function __construct(private readonly ?string $sqlState) {}

            public function process(TradeEventPayload $event): ProcessingOutcome
            {
                $this->calls++;

                if ($this->sqlState === null) {
                    return ProcessingOutcome::Applied;
                }

                $previous = new PDOException('db error');
                $previous->errorInfo = [$this->sqlState, 0, 'db error'];

                throw new QueryException('pgsql', 'select 1', [], $previous);
            }
        };

        $this->app->instance(AppliesTradeEvents::class, $processor);

        return $processor;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function consumed(string $body, string $key = '5012345', array $headers = []): ConsumedMessage
    {
        return new ConsumedMessage(
            topicName: app(TradeLedgerConfig::class)->eventsTopic(),
            partition: 1,
            headers: $headers,
            body: $body,
            key: $key,
            offset: 42,
        );
    }
}
