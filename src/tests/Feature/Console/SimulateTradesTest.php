<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use App\Simulation\TradeSimulator;
use Junges\Kafka\Contracts\ProducerMessage;
use Junges\Kafka\Facades\Kafka;
use Tests\TestCase;

final class SimulateTradesTest extends TestCase
{
    public function test_same_seed_publishes_the_same_payloads(): void
    {
        $first = $this->publishWithSeed(42);
        $second = $this->publishWithSeed(42);

        $this->assertNotSame([], $first);
        $this->assertSame($first, $second);
    }

    public function test_different_seeds_publish_different_payloads(): void
    {
        $first = $this->publishWithSeed(42);
        $second = $this->publishWithSeed(43);

        $this->assertNotSame($first, $second);
    }

    /**
     * @return list<array{key: string|null, body: string}>
     */
    private function publishWithSeed(int $seed): array
    {
        Kafka::fake();

        $summary = app(TradeSimulator::class)->run(
            count: 40,
            duplicateRate: 0.05,
            reorderRate: 0.05,
            malformedRate: 0.10,
            seed: $seed,
        );

        $published = [];

        Kafka::assertPublishedTimes($summary['published'], function (ProducerMessage $message) use (&$published): bool {
            $body = $message->getBody();
            $published[] = [
                'key' => $message->getKey(),
                'body' => is_string($body) ? $body : (string) $body,
            ];

            return true;
        });

        return $published;
    }
}
