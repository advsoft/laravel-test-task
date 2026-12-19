<?php

declare(strict_types=1);

namespace App\Enums;

enum InboxOutcome: string
{
    case Applied = 'applied';
    /**
     * A late `position.opened` filled `open_price`, `opened_at` and `open_event_id`
     * on a row that a close had already created. Balance is unchanged.
     */
    case Merged = 'merged';
    case Noop = 'noop';
}
