<?php

declare(strict_types=1);

namespace Tests\Unit\Ingestion;

use App\Enums\DlqReason;
use App\Enums\EventType;
use App\Exceptions\MalformedEventException;
use App\Ingestion\TradeEventPayload;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\TradeEventFixture;
use Tests\TestCase;

final class TradeEventPayloadTest extends TestCase
{
    public function test_valid_opened_closed_and_adjusted_payloads_parse(): void
    {
        $opened = TradeEventPayload::fromJson(TradeEventFixture::json(TradeEventFixture::openedArray(5_012_345)));
        $this->assertSame(EventType::PositionOpened, $opened->eventType);
        $this->assertSame('1.50', $opened->volume);
        $this->assertSame('1.08432', $opened->price);

        $closed = TradeEventFixture::closed(5_012_345, profit: '-12.2500');
        $this->assertSame(EventType::PositionClosed, $closed->eventType);
        $this->assertSame('-12.2500', $closed->profit);

        $adjusted = TradeEventFixture::adjusted(5_012_345, profit: '-3.5000');
        $this->assertSame(EventType::BalanceAdjusted, $adjusted->eventType);
        $this->assertNull($adjusted->positionId);
        $this->assertSame('-3.5000', $adjusted->profit);
    }

    public function test_invalid_json_maps_to_invalid_json(): void
    {
        $this->assertReason('{', DlqReason::InvalidJson);
    }

    public function test_unknown_event_type_maps_to_unknown_event_type(): void
    {
        $payload = TradeEventFixture::openedArray(5_012_345, ['event_type' => 'position.updated']);

        $this->assertReason(TradeEventFixture::json($payload), DlqReason::UnknownEventType);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('schemaViolations')]
    public function test_schema_violations_map_to_schema_violation(array $overrides, bool $unsetEventId = false): void
    {
        $payload = TradeEventFixture::openedArray(5_012_345, $overrides);

        if ($unsetEventId) {
            unset($payload['event_id']);
        }

        $this->assertReason(TradeEventFixture::json($payload), DlqReason::SchemaViolation);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1?: bool}>
     */
    public static function schemaViolations(): array
    {
        return [
            'missing event_id' => [[], true],
            'float price' => [['price' => 1.08432]],
            'float volume' => [['volume' => 1.5]],
            'login as string' => [['login' => '5012345']],
            'negative volume' => [['volume' => '0.00']],
            'too many price decimals' => [['price' => '1.123456789']],
            'volume overflow digits' => [['volume' => '12345678901.00']],
            'bad symbol' => [['symbol' => 'eurusd']],
            'missing timezone' => [['occurred_at' => '2026-11-30T09:15:02']],
        ];
    }

    public function test_float_profit_on_close_is_rejected(): void
    {
        $payload = TradeEventFixture::openedArray(5_012_345, [
            'event_type' => EventType::PositionClosed->value,
            'profit' => 25.5,
        ]);

        $this->assertReason(TradeEventFixture::json($payload), DlqReason::SchemaViolation);
    }

    private function assertReason(string $raw, DlqReason $reason): void
    {
        try {
            TradeEventPayload::fromJson($raw);
            $this->fail('Expected a malformed event.');
        } catch (MalformedEventException $exception) {
            $this->assertSame($reason, $exception->reason());
        }
    }
}
