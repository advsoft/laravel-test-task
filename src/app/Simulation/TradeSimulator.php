<?php

declare(strict_types=1);

namespace App\Simulation;

use App\Enums\EventType;
use App\Enums\PositionSide;
use App\Support\NumericString;
use App\Support\TradeLedgerConfig;
use BcMath\Number;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Serializers\NullSerializer;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class TradeSimulator
{
    private const int POSITION_TICKET_BASE = 20_000_000;

    private const int POSITION_TICKET_SEED_MODULUS = 1_000_000;

    private const int POSITION_TICKET_STRIDE = 1_000_000;

    private const string OCCURRED_AT_START = '2026-01-01T00:00:00Z';

    public function __construct(
        private readonly TradeLedgerConfig $config,
        private readonly SymbolCatalog $catalog,
    ) {}

    /**
     * @return array{
     *     published: int,
     *     duplicates: int,
     *     reorders: int,
     *     malformed: int,
     *     seed: int
     * }
     */
    public function run(
        int $count,
        float $duplicateRate,
        float $reorderRate,
        float $malformedRate,
        int $seed,
    ): array {
        $random = new Randomizer(new Mt19937($seed));
        $logins = $this->logins();
        $symbols = $this->catalog->all();
        $prices = [];

        foreach ($symbols as $spec) {
            $prices[$spec->symbol] = $spec->startPrice;
        }

        $published = 0;
        $duplicates = 0;
        $reorders = 0;
        $malformed = 0;
        $positionId = $this->startingPositionId($seed);
        $occurred = CarbonImmutable::parse(self::OCCURRED_AT_START)->utc();

        while ($published < $count) {
            $login = $logins[$random->getInt(0, count($logins) - 1)];
            $spec = $symbols[$random->getInt(0, count($symbols) - 1)];
            $side = $random->getInt(0, 1) === 0 ? PositionSide::Buy : PositionSide::Sell;
            $volume = $this->volume($random);
            $openPrice = $this->walk($prices[$spec->symbol], $spec, $random);
            $closePrice = $this->walk($openPrice, $spec, $random);
            $prices[$spec->symbol] = $closePrice;
            $profit = $this->profit($spec, $side, $volume, $openPrice, $closePrice);
            $ticket = $positionId++;
            $occurred = $occurred->addSeconds($random->getInt(1, 30));

            $open = $this->positionPayload(
                $random,
                EventType::PositionOpened,
                $login,
                $ticket,
                $spec->symbol,
                $side,
                $volume,
                $openPrice,
                '0.00',
                $occurred,
            );
            $close = $this->positionPayload(
                $random,
                EventType::PositionClosed,
                $login,
                $ticket,
                $spec->symbol,
                $side,
                $volume,
                $closePrice,
                $profit,
                $occurred->addSeconds($random->getInt(5, 120)),
            );

            $openJson = json_encode($open, JSON_THROW_ON_ERROR);
            $closeJson = json_encode($close, JSON_THROW_ON_ERROR);

            $reorder = $this->chance($random, $reorderRate);
            $sequence = $reorder ? [$closeJson, $openJson] : [$openJson, $closeJson];

            if ($reorder) {
                $reorders++;
            }

            foreach ($sequence as $body) {
                if ($published >= $count) {
                    break 2;
                }

                $this->publish((string) $login, $body);
                $published++;

                if ($published < $count && $this->chance($random, $duplicateRate)) {
                    $this->publish((string) $login, $body);
                    $published++;
                    $duplicates++;
                }
            }

            if ($published < $count && $random->getInt(1, 8) === 1) {
                $adjustProfit = $this->chance($random, 0.5) ? '15.2500' : '-8.5000';
                $adjust = [
                    'event_id' => $this->uuid($random),
                    'event_type' => EventType::BalanceAdjusted->value,
                    'occurred_at' => $occurred->toIso8601ZuluString(),
                    'login' => $login,
                    'position_id' => null,
                    'symbol' => null,
                    'side' => null,
                    'volume' => null,
                    'price' => null,
                    'profit' => $adjustProfit,
                    'currency' => DatabaseSeeder::DEMO_CURRENCY,
                    'comment' => null,
                ];
                $this->publish((string) $login, json_encode($adjust, JSON_THROW_ON_ERROR));
                $published++;
            }

            if ($published < $count && $this->chance($random, $malformedRate)) {
                [$key, $body] = $this->malformed($random, $login);
                $this->publish($key, $body);
                $published++;
                $malformed++;
            }
        }

        return [
            'published' => $published,
            'duplicates' => $duplicates,
            'reorders' => $reorders,
            'malformed' => $malformed,
            'seed' => $seed,
        ];
    }

    /**
     * @return list<int>
     */
    private function logins(): array
    {
        $logins = [];

        foreach (DatabaseSeeder::DEMO_USERS as $user) {
            foreach ($user['logins'] as $login) {
                $logins[] = $login;
            }
        }

        return $logins;
    }

    private function publish(string $key, string $body): void
    {
        Kafka::publishSync($this->config->eventsTopic())
            ->withSerializer(new NullSerializer)
            ->withKey($key)
            ->withBody($body)
            ->send();
    }

    private function volume(Randomizer $random): string
    {
        $hundredths = $random->getInt(1, 500);

        return (string) (new Number((string) $hundredths))->div(100)->round(2);
    }

    private function walk(string $price, SymbolSpec $spec, Randomizer $random): string
    {
        $deltaHundredths = $random->getInt(-20, 20);
        $step = (new Number((string) $deltaHundredths))->div(10 ** $spec->priceScale);
        $next = (new Number(NumericString::of($price)))->add($step);

        if ($next->compare(0) <= 0) {
            $next = new Number(NumericString::of($spec->startPrice));
        }

        return (string) $next->round($spec->priceScale);
    }

    private function profit(
        SymbolSpec $spec,
        PositionSide $side,
        string $volume,
        string $openPrice,
        string $closePrice,
    ): string {
        $diff = $side === PositionSide::Buy
            ? (new Number(NumericString::of($closePrice)))->sub(NumericString::of($openPrice))
            : (new Number(NumericString::of($openPrice)))->sub(NumericString::of($closePrice));

        $profit = $diff->mul(NumericString::of($volume))->mul(NumericString::of($spec->contractSize));

        if ($spec->quoteCurrency !== DatabaseSeeder::DEMO_CURRENCY) {
            $profit = $profit->div(NumericString::of($closePrice));
        }

        return (string) $profit->round(4);
    }

    /**
     * @return array<string, mixed>
     */
    private function positionPayload(
        Randomizer $random,
        EventType $type,
        int $login,
        int $positionId,
        string $symbol,
        PositionSide $side,
        string $volume,
        string $price,
        string $profit,
        CarbonImmutable $occurredAt,
    ): array {
        return [
            'event_id' => $this->uuid($random),
            'event_type' => $type->value,
            'occurred_at' => $occurredAt->toIso8601ZuluString(),
            'login' => $login,
            'position_id' => $positionId,
            'symbol' => $symbol,
            'side' => $side->value,
            'volume' => $volume,
            'price' => $price,
            'profit' => $profit,
            'currency' => DatabaseSeeder::DEMO_CURRENCY,
            'comment' => null,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function malformed(Randomizer $random, int $login): array
    {
        $kind = $random->getInt(0, 4);

        return match ($kind) {
            0 => [(string) $login, '{not-json'],
            1 => [(string) $login, json_encode([
                'event_type' => EventType::PositionOpened->value,
                'occurred_at' => '2026-11-30T09:15:02.123Z',
                'login' => $login,
                'position_id' => 1,
                'symbol' => 'EURUSD',
                'side' => 'buy',
                'volume' => '1.00',
                'price' => '1.08000',
                'currency' => 'USD',
            ], JSON_THROW_ON_ERROR)],
            2 => [(string) $login, json_encode([
                'event_id' => $this->uuid($random),
                'event_type' => EventType::PositionOpened->value,
                'occurred_at' => '2026-11-30T09:15:02.123Z',
                'login' => $login,
                'position_id' => 1,
                'symbol' => 'EURUSD',
                'side' => 'buy',
                'volume' => '1.00',
                'price' => 1.08,
                'currency' => 'USD',
            ], JSON_THROW_ON_ERROR)],
            3 => [(string) $login, json_encode([
                'event_id' => $this->uuid($random),
                'event_type' => 'position.updated',
                'occurred_at' => '2026-11-30T09:15:02.123Z',
                'login' => $login,
                'currency' => 'USD',
            ], JSON_THROW_ON_ERROR)],
            default => ['9999999', json_encode([
                'event_id' => $this->uuid($random),
                'event_type' => EventType::BalanceAdjusted->value,
                'occurred_at' => '2026-11-30T09:15:02.123Z',
                'login' => 9_999_999,
                'position_id' => null,
                'symbol' => null,
                'side' => null,
                'volume' => null,
                'price' => null,
                'profit' => '1.00',
                'currency' => 'USD',
            ], JSON_THROW_ON_ERROR)],
        };
    }

    private function chance(Randomizer $random, float $rate): bool
    {
        if ($rate <= 0) {
            return false;
        }

        return ($random->getInt(1, 10_000) / 10_000) <= $rate;
    }

    private function startingPositionId(int $seed): int
    {
        $normalized = $seed === PHP_INT_MIN ? 0 : abs($seed);

        return self::POSITION_TICKET_BASE
            + ($normalized % self::POSITION_TICKET_SEED_MODULUS) * self::POSITION_TICKET_STRIDE;
    }

    private function uuid(Randomizer $random): string
    {
        $bytes = $random->getBytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
