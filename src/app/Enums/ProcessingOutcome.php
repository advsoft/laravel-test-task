<?php

declare(strict_types=1);

namespace App\Enums;

enum ProcessingOutcome: string
{
    case Applied = 'applied';
    /**
     * A late `position.opened` filled `open_price`, `opened_at` and `open_event_id`
     * on a row that a close had already created. Balance is unchanged.
     */
    case Merged = 'merged';
    case Noop = 'noop';
    case Duplicate = 'duplicate';

    public function inboxOutcome(): ?InboxOutcome
    {
        return match ($this) {
            self::Applied => InboxOutcome::Applied,
            self::Merged => InboxOutcome::Merged,
            self::Noop => InboxOutcome::Noop,
            self::Duplicate => null,
        };
    }

    public function shouldBroadcast(): bool
    {
        return $this === self::Applied || $this === self::Merged;
    }
}
