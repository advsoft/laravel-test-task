<?php

declare(strict_types=1);

return [
    'topics' => [
        'events' => env('TRADE_LEDGER_TOPIC_EVENTS', 'mt5.trade-events'),
        'retry' => [
            1 => env('TRADE_LEDGER_TOPIC_RETRY_1', 'mt5.trade-events.retry.1'),
            2 => env('TRADE_LEDGER_TOPIC_RETRY_2', 'mt5.trade-events.retry.2'),
            3 => env('TRADE_LEDGER_TOPIC_RETRY_3', 'mt5.trade-events.retry.3'),
            4 => env('TRADE_LEDGER_TOPIC_RETRY_4', 'mt5.trade-events.retry.4'),
        ],
        'dlq' => env('TRADE_LEDGER_TOPIC_DLQ', 'mt5.trade-events.dlq'),
    ],

    'consumer_group' => env('TRADE_LEDGER_CONSUMER_GROUP', 'trade-ledger'),

    'retry_consumer_groups' => [
        1 => env('TRADE_LEDGER_RETRY_CONSUMER_GROUP_1', 'trade-ledger-retry-1'),
        2 => env('TRADE_LEDGER_RETRY_CONSUMER_GROUP_2', 'trade-ledger-retry-2'),
        3 => env('TRADE_LEDGER_RETRY_CONSUMER_GROUP_3', 'trade-ledger-retry-3'),
        4 => env('TRADE_LEDGER_RETRY_CONSUMER_GROUP_4', 'trade-ledger-retry-4'),
    ],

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
        'summary_default_days' => 30,
        'summary_max_days' => 366,
    ],

    'pricing' => [
        'endpoint' => env('TRADE_LEDGER_PRICING_ENDPOINT', ''),
        'connect_timeout_seconds' => (int) env('TRADE_LEDGER_PRICING_CONNECT_TIMEOUT_SECONDS', 1),
        'timeout_seconds' => (int) env('TRADE_LEDGER_PRICING_TIMEOUT_SECONDS', 2),
        'cache_store' => env('TRADE_LEDGER_PRICING_CACHE_STORE', 'redis'),
        'cache_ttl_seconds' => (int) env('TRADE_LEDGER_PRICING_CACHE_TTL_SECONDS', 5),
        'lock_ttl_seconds' => (int) env('TRADE_LEDGER_PRICING_LOCK_TTL_SECONDS', 5),
        'lock_wait_seconds' => (int) env('TRADE_LEDGER_PRICING_LOCK_WAIT_SECONDS', 4),
    ],

    'frontend' => [
        'positions_widget_per_page' => (int) env('TRADE_LEDGER_POSITIONS_WIDGET_PER_PAGE', 10),
        'positions_poll_interval_ms' => (int) env('TRADE_LEDGER_POSITIONS_POLL_INTERVAL_MS', 5000),
        'reverb_public_host' => env('TRADE_LEDGER_REVERB_PUBLIC_HOST', 'localhost'),
        'reverb_public_port' => (int) env('TRADE_LEDGER_REVERB_PUBLIC_PORT', 8082),
        'reverb_public_scheme' => env('TRADE_LEDGER_REVERB_PUBLIC_SCHEME', 'http'),
    ],
];
