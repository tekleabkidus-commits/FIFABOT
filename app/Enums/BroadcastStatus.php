<?php

declare(strict_types=1);

namespace App\Enums;

enum BroadcastStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Preparing = 'preparing';
    case Sending = 'sending';
    case Paused = 'paused';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    /** Wording admins see. */
    public function label(): string
    {
        return match ($this) {
            self::Preparing => 'Starting',
            self::Completed => 'Sent',
            default => ucfirst($this->value),
        };
    }

    /** Filament colour name. */
    public function tone(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Scheduled => 'info',
            self::Preparing, self::Sending, self::Paused => 'warning',
            self::Completed => 'success',
            self::Failed => 'danger',
        };
    }

    /** Statuses from which no further sending can ever happen. */
    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::Failed], true);
    }
}
