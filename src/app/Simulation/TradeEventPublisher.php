<?php

declare(strict_types=1);

namespace App\Simulation;

use App\Support\TradeLedgerConfig;
use Junges\Kafka\Facades\Kafka;
use Junges\Kafka\Message\Serializers\NullSerializer;

final class TradeEventPublisher
{
    public function __construct(private readonly TradeLedgerConfig $config) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function publish(int $login, array $payload): void
    {
        Kafka::publishSync($this->config->eventsTopic())
            ->withSerializer(new NullSerializer)
            ->withKey((string) $login)
            ->withBody(json_encode($payload, JSON_THROW_ON_ERROR))
            ->send();
    }
}
