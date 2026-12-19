<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DlqReason;
use RuntimeException;

final class CurrencyMismatchException extends RuntimeException implements PoisonMessageException
{
    public function __construct(int $login, string $eventCurrency, string $accountCurrency)
    {
        parent::__construct(
            "Currency [{$eventCurrency}] does not match account [{$login}] currency [{$accountCurrency}].",
        );
    }

    public function reason(): DlqReason
    {
        return DlqReason::CurrencyMismatch;
    }
}
