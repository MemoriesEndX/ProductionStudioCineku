<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case PROPOSED = 'proposed';
    case CONTACTED = 'contacted';
    case PENDING_CONFIRMATION = 'pending_confirmation';
    case CONFIRMED = 'confirmed';
    case DECLINED = 'declined';
    case IN_PROGRESS = 'in_progress';
    case COMPLETED = 'completed';
    case CANCELLED = 'cancelled';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PROPOSED => [self::CONTACTED, self::PENDING_CONFIRMATION, self::CONFIRMED, self::DECLINED, self::CANCELLED],
            self::CONTACTED => [self::PENDING_CONFIRMATION, self::CONFIRMED, self::DECLINED, self::CANCELLED],
            self::PENDING_CONFIRMATION => [self::CONFIRMED, self::DECLINED, self::CANCELLED],
            self::CONFIRMED => [self::IN_PROGRESS, self::COMPLETED, self::CANCELLED],
            self::IN_PROGRESS => [self::COMPLETED, self::CANCELLED],
            self::DECLINED => [self::PROPOSED, self::CONTACTED, self::CANCELLED],
            self::COMPLETED => [],
            self::CANCELLED => [self::PROPOSED],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isActive(): bool
    {
        return ! in_array($this, [self::CANCELLED, self::DECLINED], true);
    }
}
