<?php

declare(strict_types=1);

namespace App\Enums;

enum ApiErrorCode: string
{
    case Unauthenticated = 'unauthenticated';
    case NotFound = 'not_found';
    case ValidationFailed = 'validation_failed';
    case TooManyRequests = 'too_many_requests';
    case ServerError = 'server_error';
    case Forbidden = 'forbidden';
    case MethodNotAllowed = 'method_not_allowed';

    public function message(): string
    {
        return match ($this) {
            self::Unauthenticated => 'Unauthenticated.',
            self::NotFound => 'Resource not found.',
            self::ValidationFailed => 'The given data was invalid.',
            self::TooManyRequests => 'Too many requests.',
            self::ServerError => 'Server error.',
            self::Forbidden => 'This action is unauthorized.',
            self::MethodNotAllowed => 'Method not allowed.',
        };
    }
}
