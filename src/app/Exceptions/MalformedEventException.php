<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DlqReason;
use RuntimeException;
use Throwable;

final class MalformedEventException extends RuntimeException implements PoisonMessageException
{
    public function __construct(
        private readonly DlqReason $reason,
        string $message,
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function reason(): DlqReason
    {
        return $this->reason;
    }
}
