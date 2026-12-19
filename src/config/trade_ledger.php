<?php

declare(strict_types=1);

return [
    'topics' => [
        'events' => env('TRADE_LEDGER_TOPIC_EVENTS', 'mt5.trade-events'),
        'retry' => env('TRADE_LEDGER_TOPIC_RETRY', 'mt5.trade-events.retry'),
        'dlq' => env('TRADE_LEDGER_TOPIC_DLQ', 'mt5.trade-events.dlq'),
    ],

    'consumer_group' => env('TRADE_LEDGER_CONSUMER_GROUP', 'trade-ledger'),

    'retry_consumer_group' => env('TRADE_LEDGER_RETRY_CONSUMER_GROUP', 'trade-ledger-retry'),

    'retry' => [
        'max_attempts' => (int) env('TRADE_LEDGER_RETRY_MAX_ATTEMPTS', 5),
        'base_delay_ms' => (int) env('TRADE_LEDGER_RETRY_BASE_DELAY_MS', 200),
        'jitter_ratio' => env('TRADE_LEDGER_RETRY_JITTER_RATIO', '0.20'),
    ],

    'ingestion' => [
        'log_channel' => env('TRADE_LEDGER_INGESTION_LOG_CHANNEL', 'ingestion'),
        'db_circuit_cooldown_ms' => (int) env('TRADE_LEDGER_DB_CIRCUIT_COOLDOWN_MS', 1000),
    ],

    'api' => [
        'login_attempts_per_minute' => (int) env('TRADE_LEDGER_LOGIN_ATTEMPTS_PER_MINUTE', 5),
        'positions_per_page' => 50,
        'positions_max_per_page' => 100,
    ],
];
