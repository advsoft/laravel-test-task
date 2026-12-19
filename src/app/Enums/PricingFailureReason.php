<?php

declare(strict_types=1);

namespace App\Enums;

enum PricingFailureReason: string
{
    case Fault = 'fault';
    case Timeout = 'timeout';
    case Connection = 'connection';
    case Transport = 'transport';
    case MalformedResponse = 'malformed_response';
    case LockTimeout = 'lock_timeout';
    case CacheUnavailable = 'cache_unavailable';
}
