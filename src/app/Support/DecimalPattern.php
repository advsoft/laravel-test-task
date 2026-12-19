<?php

declare(strict_types=1);

namespace App\Support;

final class DecimalPattern
{
    public const string PRICE = '/^\d{1,12}(\.\d{1,8})?$/';
}
