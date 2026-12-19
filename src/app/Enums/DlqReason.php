<?php

declare(strict_types=1);

namespace App\Enums;

enum DlqReason: string
{
    case InvalidJson = 'invalid_json';
    case SchemaViolation = 'schema_violation';
    case UnknownEventType = 'unknown_event_type';
    case UnknownAccount = 'unknown_account';
    case CurrencyMismatch = 'currency_mismatch';
    case RetriesExhausted = 'retries_exhausted';
    case ProcessingError = 'processing_error';
}
