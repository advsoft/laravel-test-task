<?php

declare(strict_types=1);

namespace App\Enums;

enum QuoteSource: string
{
    case Cache = 'cache';
    case Soap = 'soap';
}
