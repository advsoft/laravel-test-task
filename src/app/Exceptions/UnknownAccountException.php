<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DlqReason;
use RuntimeException;

final class UnknownAccountException extends RuntimeException implements PoisonMessageException
{
    public function __construct(int $login)
    {
        parent::__construct("Unknown trading account login [{$login}].");
    }

    public function reason(): DlqReason
    {
        return DlqReason::UnknownAccount;
    }
}
