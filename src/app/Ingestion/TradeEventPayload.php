<?php

declare(strict_types=1);

namespace App\Ingestion;

use App\Enums\DlqReason;
use App\Enums\EventType;
use App\Enums\PositionSide;
use App\Exceptions\MalformedEventException;
use App\Models\Position;
use App\Support\NumericString;
use BcMath\Number;
use Carbon\CarbonImmutable;
use JsonException;

final readonly class TradeEventPayload
{
    private const string UUID_PATTERN = '/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    private const string CURRENCY_PATTERN = '/^[A-Z]{3}$/';

    private const string VOLUME_PATTERN = '/^\d{1,10}(\.\d{1,2})?$/';

    private const string PRICE_PATTERN = '/^\d{1,12}(\.\d{1,8})?$/';

    private const string PROFIT_PATTERN = '/^-?\d{1,16}(\.\d{1,4})?$/';

    private const int COMMENT_MAX_LENGTH = 255;

    public function __construct(
        public string $eventId,
        public EventType $eventType,
        public CarbonImmutable $occurredAt,
        public int $login,
        public ?int $positionId,
        public ?string $symbol,
        public ?PositionSide $side,
        public ?string $volume,
        public ?string $price,
        public ?string $profit,
        public string $currency,
        public ?string $comment,
        public string $rawSha256,
    ) {}

    public static function fromJson(string $raw): self
    {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new MalformedEventException(DlqReason::InvalidJson, 'Payload is not valid JSON.', 0, $exception);
        }

        if (! is_array($decoded) || array_is_list($decoded)) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Payload must be a JSON object.');
        }

        $eventId = self::requiredUuid($decoded, 'event_id');
        $eventType = self::eventType($decoded);
        $occurredAt = self::occurredAt($decoded);
        $login = self::requiredPositiveInt($decoded, 'login');
        $currency = self::currency($decoded);
        $comment = self::comment($decoded);

        if ($eventType->isPositionEvent()) {
            $positionId = self::requiredPositiveInt($decoded, 'position_id');
            $symbol = self::symbol($decoded);
            $side = self::side($decoded);
            $volume = self::positiveDecimal($decoded, 'volume', self::VOLUME_PATTERN);
            $price = self::positiveDecimal($decoded, 'price', self::PRICE_PATTERN);
            $profit = $eventType === EventType::PositionClosed
                ? self::signedDecimal($decoded, 'profit', self::PROFIT_PATTERN)
                : self::optionalSignedDecimal($decoded, 'profit', self::PROFIT_PATTERN);
        } else {
            self::assertNull($decoded, 'position_id');
            self::assertNull($decoded, 'symbol');
            self::assertNull($decoded, 'side');
            self::assertNull($decoded, 'volume');
            self::assertNull($decoded, 'price');
            $positionId = null;
            $symbol = null;
            $side = null;
            $volume = null;
            $price = null;
            $profit = self::signedDecimal($decoded, 'profit', self::PROFIT_PATTERN);
        }

        return new self(
            eventId: $eventId,
            eventType: $eventType,
            occurredAt: $occurredAt,
            login: $login,
            positionId: $positionId,
            symbol: $symbol,
            side: $side,
            volume: $volume,
            price: $price,
            profit: $profit,
            currency: $currency,
            comment: $comment,
            rawSha256: hash('sha256', $raw),
        );
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function requiredUuid(array $decoded, string $field): string
    {
        $value = $decoded[$field] ?? null;

        if (! is_string($value) || preg_match(self::UUID_PATTERN, $value) !== 1) {
            throw new MalformedEventException(DlqReason::SchemaViolation, "Field [{$field}] must be a UUID.");
        }

        return strtolower($value);
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function eventType(array $decoded): EventType
    {
        $value = $decoded['event_type'] ?? null;

        if (! is_string($value) || $value === '') {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [event_type] is required.');
        }

        $eventType = EventType::tryFrom($value);

        if ($eventType === null) {
            throw new MalformedEventException(DlqReason::UnknownEventType, "Unknown event type [{$value}].");
        }

        return $eventType;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function occurredAt(array $decoded): CarbonImmutable
    {
        $value = $decoded['occurred_at'] ?? null;

        if (! is_string($value) || $value === '') {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [occurred_at] is required.');
        }

        try {
            $parsed = CarbonImmutable::parse($value);
        } catch (\Throwable $exception) {
            throw new MalformedEventException(
                DlqReason::SchemaViolation,
                'Field [occurred_at] must be an ISO 8601 timestamp with timezone.',
                0,
                $exception,
            );
        }

        if (! preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            throw new MalformedEventException(
                DlqReason::SchemaViolation,
                'Field [occurred_at] must be an ISO 8601 timestamp with timezone.',
            );
        }

        return $parsed->utc();
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function requiredPositiveInt(array $decoded, string $field): int
    {
        $value = $decoded[$field] ?? null;

        if (! is_int($value) || $value < 1) {
            throw new MalformedEventException(DlqReason::SchemaViolation, "Field [{$field}] must be a positive integer.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function currency(array $decoded): string
    {
        $value = $decoded['currency'] ?? null;

        if (! is_string($value) || preg_match(self::CURRENCY_PATTERN, $value) !== 1) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [currency] must be 3 uppercase letters.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function comment(array $decoded): ?string
    {
        if (! array_key_exists('comment', $decoded) || $decoded['comment'] === null) {
            return null;
        }

        $value = $decoded['comment'];

        if (! is_string($value)) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [comment] must be a string.');
        }

        if (mb_strlen(trim($value)) > self::COMMENT_MAX_LENGTH) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [comment] exceeds 255 characters.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function symbol(array $decoded): string
    {
        $value = $decoded['symbol'] ?? null;

        if (! is_string($value) || preg_match(Position::SYMBOL_PATTERN, $value) !== 1) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [symbol] is invalid.');
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function side(array $decoded): PositionSide
    {
        $value = $decoded['side'] ?? null;

        if (! is_string($value)) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [side] is required.');
        }

        $side = PositionSide::tryFrom($value);

        if ($side === null) {
            throw new MalformedEventException(DlqReason::SchemaViolation, 'Field [side] must be buy or sell.');
        }

        return $side;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function positiveDecimal(array $decoded, string $field, string $pattern): string
    {
        $value = self::decimalString($decoded, $field, $pattern);

        if ((new Number(NumericString::of($value)))->compare(0) <= 0) {
            throw new MalformedEventException(DlqReason::SchemaViolation, "Field [{$field}] must be greater than 0.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function signedDecimal(array $decoded, string $field, string $pattern): string
    {
        return self::decimalString($decoded, $field, $pattern);
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function optionalSignedDecimal(array $decoded, string $field, string $pattern): ?string
    {
        if (! array_key_exists($field, $decoded) || $decoded[$field] === null) {
            return null;
        }

        return self::decimalString($decoded, $field, $pattern);
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function decimalString(array $decoded, string $field, string $pattern): string
    {
        $value = $decoded[$field] ?? null;

        if (is_int($value) || is_float($value)) {
            throw new MalformedEventException(
                DlqReason::SchemaViolation,
                "Field [{$field}] must be a decimal string.",
            );
        }

        if (! is_string($value) || preg_match($pattern, $value) !== 1) {
            throw new MalformedEventException(DlqReason::SchemaViolation, "Field [{$field}] is not a valid decimal string.");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $decoded
     */
    private static function assertNull(array $decoded, string $field): void
    {
        if (! array_key_exists($field, $decoded) || $decoded[$field] === null) {
            return;
        }

        throw new MalformedEventException(DlqReason::SchemaViolation, "Field [{$field}] must be null.");
    }
}
