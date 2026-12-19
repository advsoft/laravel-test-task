<?php

declare(strict_types=1);

namespace App\Ingestion;

final class KafkaHeaders
{
    public const string ATTEMPTS = 'x-attempts';

    public const string RETRY_AT = 'x-retry-at';

    public const string ORIGINAL_TOPIC = 'x-original-topic';

    public const string ORIGINAL_PARTITION = 'x-original-partition';

    public const string ORIGINAL_OFFSET = 'x-original-offset';

    public const string CORRELATION_ID = 'x-correlation-id';

    public const string DLQ_REASON = 'x-dlq-reason';

    public const string ERROR_CLASS = 'x-error-class';

    public const string ERROR_MESSAGE = 'x-error-message';

    public const int ERROR_MESSAGE_MAX_LENGTH = 500;
}
