<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\DlqReason;
use Throwable;

interface PoisonMessageException extends Throwable
{
    public function reason(): DlqReason;
}
