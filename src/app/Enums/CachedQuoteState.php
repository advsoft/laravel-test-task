<?php

declare(strict_types=1);

namespace App\Enums;

enum CachedQuoteState: string
{
    case Found = 'found';
    case Missing = 'missing';
}
